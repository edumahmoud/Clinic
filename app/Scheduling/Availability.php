<?php

declare(strict_types=1);

namespace App\Scheduling;

use App\Booking\BranchTime;
use App\Booking\CapacityRelease;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What one offering's slots are, and why.
 *
 * Every slot the published week holds is answered with a state of its own - available,
 * booked, or unavailable with a reason - so no screen and no client has to guess why a
 * time cannot be taken. The rules are the booking path's own, read from the doctor's
 * schedule: a slot outside the week the clinic published, inside a leave or apology,
 * in the past, held by another patient, blocked by the doctor being busy elsewhere, or
 * on a day that has reached the doctor's cap is never offered, and it says which of
 * those it is.
 *
 * The answer is computed here rather than left to the caller: the API and the booking
 * picker read the same function, so a page can never promise a time the desk refuses.
 */
final class Availability
{
    public const STATE_AVAILABLE = 'available';

    public const STATE_BOOKED = 'booked';

    public const STATE_UNAVAILABLE = 'unavailable';

    /** A reason code travels with every unavailable slot; the client shows its own words. */
    public const REASON_OUTSIDE_SCHEDULE = 'outside_schedule';

    public const REASON_SCHEDULE_EXCEPTION = 'schedule_exception';

    public const REASON_PAST = 'past';

    public const REASON_HELD = 'held';

    public const REASON_DAILY_CAP = 'daily_cap_reached';

    public const REASON_DOCTOR_BUSY = 'doctor_busy';

    public const REASON_CLOSED = 'closed';

    /** Appointment statuses that hold a slot. */
    private const LIVE_APPOINTMENT_STATUSES = [
        'pending_approval',
        'awaiting_payment',
        'confirmed',
        'checked_in',
        'in_progress',
        'completed',
    ];

    /**
     * Restrict a reservations query to the ones that still hold their slot.
     *
     * A hold only holds while its deadline is ahead: an expired hold is a reservation
     * nobody is standing behind, and the sweep is what moves it out of these states. The
     * sweep runs on the scheduler, and a deployment whose scheduler never runs must not
     * hand a slot to a patient who abandoned checkout for ever - so the deadline is read
     * as well as the state. Which states those are is named once, in CapacityRelease.
     *
     * @param  Builder  $query
     */
    private function onlyLiveReservations($query): void
    {
        $now = CarbonImmutable::now('UTC')->toDateTimeString();

        $query->where(function ($live) use ($now): void {
            $live->where('state', 'confirmed')
                ->orWhere(function ($waiting) use ($now): void {
                    $waiting->whereIn('state', CapacityRelease::HOLDING_STATES)
                        ->where(function ($deadline) use ($now): void {
                            $deadline->whereNull('expires_at')->orWhere('expires_at', '>', $now);
                        });
                });
        });
    }

    /**
     * The slots that can still be booked: what the booking path will accept.
     *
     * @return Collection<int, array{id: string, starts_at: string, ends_at: string}>
     */
    public function forOffering(
        string $providerId,
        string $offeringId,
        CarbonImmutable $fromUtc,
        CarbonImmutable $toUtc
    ): Collection {
        return $this->timesFor($providerId, $offeringId, $fromUtc, $toUtc)
            ->where('state', self::STATE_AVAILABLE)
            ->map(static fn (array $slot): array => [
                'id' => $slot['id'],
                'starts_at' => $slot['starts_at'],
                'ends_at' => $slot['ends_at'],
            ])
            ->values();
    }

    /**
     * Every slot the published week holds in the window, each with its own state.
     *
     * @return Collection<int, array{id: string, starts_at: string, ends_at: string, state: string, reason: string|null}>
     */
    public function timesFor(
        string $providerId,
        string $offeringId,
        CarbonImmutable $fromUtc,
        CarbonImmutable $toUtc
    ): Collection {
        $offering = DB::table('doctor_service_branches')
            ->where('provider_id', $providerId)
            ->where('id', $offeringId)
            ->first(['doctor_profile_id', 'branch_id', 'duration_minutes']);

        if ($offering === null) {
            return collect();
        }

        /** @var array<string, mixed> $offeringRow */
        $offeringRow = (array) $offering;
        $doctorId = (string) ($offeringRow['doctor_profile_id'] ?? '');
        $branchId = (string) ($offeringRow['branch_id'] ?? '');

        // The week is the doctor's in this branch. His week in another branch is that
        // branch's and says nothing about when he works here, and a week written before
        // the doctor and branch columns existed is still his, reached through its offering.
        $week = DoctorWeekScope::published($providerId, $doctorId, $offeringId, $branchId);

        // No published week means the clinic has not said when this doctor works, so
        // there is nothing to offer - and nothing to explain either.
        if ($week === null) {
            return collect();
        }

        $scheduleId = (string) $week['id'];
        $timezone = (string) ($week['timezone'] ?? 'Africa/Cairo');

        // The doctor's cells, whichever service they were generated from: one grid covers
        // every service, and the service in hand decides how much of it a visit takes.
        // Only this branch's cells: the same doctor's week in another branch is not here.
        $rows = DB::table('appointment_slots')
            ->where('provider_id', $providerId)
            ->where(function ($doctor) use ($doctorId, $offeringId): void {
                $doctor->where('doctor_profile_id', $doctorId)
                    ->orWhere(function ($legacy) use ($offeringId): void {
                        $legacy->whereNull('doctor_profile_id')->where('offering_id', $offeringId);
                    });
            })
            ->when(
                $branchId !== '',
                static fn ($slots) => $slots->where('branch_id', $branchId),
            )
            ->where('status', '<>', 'cancelled')
            ->whereBetween('starts_at', [$fromUtc->utc()->toDateTimeString(), $toUtc->utc()->toDateTimeString()])
            ->orderBy('starts_at')
            ->get(['id', 'starts_at', 'ends_at', 'status', 'offering_id']);

        if ($rows->isEmpty()) {
            return collect();
        }

        // The clinic's hours are read here as well as at generation: a branch that shut
        // a day, or closed for a midday break, stops offering those times the moment the
        // hours are saved, without waiting for the week to be regenerated.
        $openingWeek = OpeningHours::forBranch(
            $providerId,
            $branchId === '' ? null : $branchId,
        );

        if ($openingWeek !== []) {
            $rows = $rows->filter(static function (object $row) use ($openingWeek, $timezone): bool {
                /** @var array<string, mixed> $slot */
                $slot = (array) $row;

                return OpeningHours::allows(
                    $openingWeek,
                    CarbonImmutable::parse((string) $slot['starts_at'], 'UTC')->setTimezone($timezone),
                    CarbonImmutable::parse((string) $slot['ends_at'], 'UTC')->setTimezone($timezone),
                );
            })->values();

            if ($rows->isEmpty()) {
                return collect();
            }
        }

        // One grid covers every service: publishing writes the doctor's week for each
        // service he sells here, so the same instant arrives once per service. A patient
        // is offered a time, not a service's copy of it, so each instant is answered once
        // - by the row that belongs to the service in hand when there is one.
        $rows = $rows
            // A row somebody is on wins first, then the row of the service in hand:
            // a booked time must read as booked for every service, not as free from
            // the one that was not booked.
            ->sortBy(static fn (object $row): string => sprintf(
                '%d-%d',
                ((array) $row)['status'] === 'open' ? 1 : 0,
                ((array) $row)['offering_id'] === $offeringId ? 0 : 1,
            ))
            ->unique(static fn (object $row): string => (string) ((array) $row)['starts_at'])
            ->values();

        /** @var array<int, string> $slotIds */
        $slotIds = $rows->map(static fn (object $row): string => (string) ((array) $row)['id'])->all();

        $booked = array_flip(DB::table('appointments')
            ->whereIn('slot_id', $slotIds)
            ->whereIn('status', self::LIVE_APPOINTMENT_STATUSES)
            ->pluck('slot_id')
            ->map(static fn (mixed $id): string => (string) $id)
            ->all());

        $heldQuery = DB::table('appointment_reservations')->whereIn('slot_id', $slotIds);
        $this->onlyLiveReservations($heldQuery);

        $held = array_flip($heldQuery
            ->pluck('slot_id')
            ->map(static fn (mixed $id): string => (string) $id)
            ->all());

        $rules = $this->rules($scheduleId);
        $exceptions = $this->exceptions($providerId, $scheduleId);
        $occupancy = $this->occupancy($providerId, $offeringId, $fromUtc, $toUtc);
        $fullDays = $this->daysAtCap($providerId, $doctorId, $offeringId, $branchId, $timezone, $fromUtc, $toUtc);

        $now = CarbonImmutable::now('UTC');

        $timed = $rows->map(function (object $row) use (
            $booked,
            $held,
            $rules,
            $exceptions,
            $occupancy,
            $fullDays,
            $timezone,
            $now
        ): array {
            /** @var array<string, mixed> $data */
            $data = (array) $row;
            $id = (string) $data['id'];
            $start = CarbonImmutable::parse((string) $data['starts_at'], 'UTC');
            $end = CarbonImmutable::parse((string) $data['ends_at'], 'UTC');

            [$state, $reason] = $this->stateOf($id, $start, $end, (string) $data['status'], $booked, $held, $rules, $exceptions, $occupancy, $fullDays, $timezone, $now);

            return [
                'id' => $id,
                'starts_at' => (string) $data['starts_at'],
                'ends_at' => (string) $data['ends_at'],
                'state' => $state,
                'reason' => $reason,
            ];
        });

        // A visit takes the time its service needs, so a start is only a start if the whole
        // visit fits: every cell the visit would cover must exist and be free. Without this
        // a 60-minute filling is offered at 09:30 on a grid cut for 30-minute cleanings.
        $minutes = app(VisitDuration::class)->forService(
            $doctorId,
            DB::table('doctor_service_branches')->where('provider_id', $providerId)->where('id', $offeringId)->value('duration_minutes'),
        )['minutes'];

        if ($minutes <= 0) {
            return $timed;
        }

        // Keyed by the instant, not by the string the database returns: a DATETIME(6) row
        // carries microseconds and a formatted instant does not, and a map that mixes the
        // two finds nothing and offers nothing.
        $byStart = [];
        foreach ($timed as $row) {
            $byStart[CarbonImmutable::parse((string) $row['starts_at'], 'UTC')->toDateTimeString()] = $row;
        }

        // The fit only decides what may be *taken*. A cell that is taken, held or outside
        // the week is still answered as such: hiding it would tell a patient the hour does
        // not exist when it exists and is busy.
        $busy = $timed->filter(static fn (array $row): bool => $row['state'] !== self::STATE_AVAILABLE);
        $open = $timed->filter(static fn (array $row): bool => $row['state'] === self::STATE_AVAILABLE);

        return $open
            ->filter(function (array $row) use ($byStart, $minutes): bool {
                $cursor = CarbonImmutable::parse((string) $row['starts_at'], 'UTC');
                $end = $cursor->addMinutes($minutes);

                while ($cursor->lessThan($end)) {
                    $cell = $byStart[$cursor->toDateTimeString()] ?? null;

                    // A gap in the grid is a gap in the visit: no cell, no booking.
                    if ($cell === null || $cell['state'] !== self::STATE_AVAILABLE) {
                        return false;
                    }

                    $cellEnd = CarbonImmutable::parse((string) $cell['ends_at'], 'UTC');
                    $cursor = $cellEnd->greaterThan($cursor) ? $cellEnd : $cursor->addMinutes(5);
                }

                return true;
            })
            // What the patient is offered is the visit, not the cell it starts on: a
            // 60-minute filling reads 09:00–10:00, not 09:00–09:30.
            ->map(static function (array $row) use ($minutes): array {
                $start = CarbonImmutable::parse((string) $row['starts_at'], 'UTC');

                $row['ends_at'] = $start->addMinutes($minutes)->toDateTimeString();

                return $row;
            })
            ->concat($busy)
            ->sortBy(static fn (array $row): string => (string) $row['starts_at'])
            ->values();
    }

    /**
     * One slot's answer. The order matters: a booked hour is booked whatever else is
     * true of it, and a reason a person can act on comes before one they cannot.
     *
     * @param  array<string, int>  $booked
     * @param  array<string, int>  $held
     * @param  array<int, array{weekday: int, from: int, to: int, break_from: int|null, break_to: int|null}>  $rules
     * @param  array<int, array{start: CarbonImmutable, end: CarbonImmutable}>  $exceptions
     * @param  array<int, array{start: CarbonImmutable, end: CarbonImmutable}>  $occupancy
     * @param  array<string, true>  $fullDays
     * @return array{0: string, 1: string|null}
     */
    private function stateOf(
        string $id,
        CarbonImmutable $start,
        CarbonImmutable $end,
        string $status,
        array $booked,
        array $held,
        array $rules,
        array $exceptions,
        array $occupancy,
        array $fullDays,
        string $timezone,
        CarbonImmutable $now
    ): array {
        if (isset($booked[$id])) {
            return [self::STATE_BOOKED, null];
        }

        if ($start->lessThanOrEqualTo($now)) {
            return [self::STATE_UNAVAILABLE, self::REASON_PAST];
        }

        if (isset($held[$id])) {
            return [self::STATE_UNAVAILABLE, self::REASON_HELD];
        }

        // The doctor's own week: a row that the published rules do not cover is not a
        // time the doctor works, whoever wrote the row.
        if (! $this->insideRules($start, $end, $rules, $timezone)) {
            return [self::STATE_UNAVAILABLE, self::REASON_OUTSIDE_SCHEDULE];
        }

        foreach ($exceptions as $exception) {
            if ($start->lessThan($exception['end']) && $end->greaterThan($exception['start'])) {
                return [self::STATE_UNAVAILABLE, self::REASON_SCHEDULE_EXCEPTION];
            }
        }

        foreach ($occupancy as $block) {
            if ($start->lessThan($block['end']) && $end->greaterThan($block['start'])) {
                return [self::STATE_UNAVAILABLE, self::REASON_DOCTOR_BUSY];
            }
        }

        if ($status !== 'open') {
            return [self::STATE_UNAVAILABLE, self::REASON_CLOSED];
        }

        $day = $start->setTimezone($timezone)->format('Y-m-d');

        if (isset($fullDays[$day])) {
            return [self::STATE_UNAVAILABLE, self::REASON_DAILY_CAP];
        }

        return [self::STATE_AVAILABLE, null];
    }

    /**
     * Does this slot sit inside one of the published week's windows, clear of its break?
     *
     * @param  array<int, array{weekday: int, from: int, to: int, break_from: int|null, break_to: int|null}>  $rules
     */
    private function insideRules(CarbonImmutable $start, CarbonImmutable $end, array $rules, string $timezone): bool
    {
        // A published week always carries its windows - the catalogue refuses to publish
        // an empty one - so this only answers for a schedule written by hand, where
        // nothing contradicts the row.
        if ($rules === []) {
            return true;
        }

        $localStart = $start->setTimezone($timezone);
        $localEnd = $end->setTimezone($timezone);
        $weekday = (int) $localStart->dayOfWeek;
        $from = $localStart->hour * 60 + $localStart->minute;
        $to = $localEnd->hour * 60 + $localEnd->minute;

        foreach ($rules as $rule) {
            if ($rule['weekday'] !== $weekday) {
                continue;
            }

            if ($from < $rule['from'] || $to > $rule['to']) {
                continue;
            }

            $breakFrom = $rule['break_from'];
            $breakTo = $rule['break_to'];

            if ($breakFrom !== null && $breakTo !== null && $from < $breakTo && $to > $breakFrom) {
                continue;
            }

            return true;
        }

        return false;
    }

    /**
     * The published week's windows, in minutes of the day.
     *
     * @return array<int, array{weekday: int, from: int, to: int, break_from: int|null, break_to: int|null}>
     */
    private function rules(string $scheduleId): array
    {
        return DB::table('doctor_schedule_rules')
            ->where('schedule_id', $scheduleId)
            ->get(['weekday', 'local_start', 'local_end', 'break_start', 'break_end'])
            ->map(static function (object $rule): array {
                /** @var array<string, mixed> $row */
                $row = (array) $rule;

                return [
                    'weekday' => (int) $row['weekday'],
                    'from' => self::minutesOfDay((string) $row['local_start']),
                    'to' => self::minutesOfDay((string) $row['local_end']),
                    'break_from' => $row['break_start'] === null ? null : self::minutesOfDay((string) $row['break_start']),
                    'break_to' => $row['break_end'] === null ? null : self::minutesOfDay((string) $row['break_end']),
                ];
            })
            ->all();
    }

    private static function minutesOfDay(string $time): int
    {
        $parts = explode(':', substr($time, 0, 5));

        return ((int) $parts[0] * 60) + (int) ($parts[1] ?? 0);
    }

    /**
     * The days off the clinic recorded: a leave, a closure, a holiday, or a doctor's
     * apology. All of them are the same answer to a patient.
     *
     * @return array<int, array{start: CarbonImmutable, end: CarbonImmutable}>
     */
    private function exceptions(string $providerId, string $scheduleId): array
    {
        return DB::table('schedule_exceptions')
            ->where('provider_id', $providerId)
            ->where('schedule_id', $scheduleId)
            ->where('approval_state', 'approved')
            ->whereIn('exception_type', ['leave', 'closure', 'holiday'])
            ->get(['starts_at', 'ends_at'])
            ->map(static function (object $row): array {
                /** @var array<string, mixed> $data */
                $data = (array) $row;

                return [
                    'start' => CarbonImmutable::parse((string) $data['starts_at'], 'UTC'),
                    'end' => CarbonImmutable::parse((string) $data['ends_at'], 'UTC'),
                ];
            })
            ->all();
    }

    /**
     * Hours the doctor is busy somewhere else, so the week still holds a row but the
     * doctor does not.
     *
     * @return array<int, array{start: CarbonImmutable, end: CarbonImmutable}>
     */
    private function occupancy(
        string $providerId,
        string $offeringId,
        CarbonImmutable $fromUtc,
        CarbonImmutable $toUtc
    ): array {
        $doctorId = DB::table('doctor_service_branches')
            ->where('id', $offeringId)
            ->value('doctor_profile_id');

        if (! is_string($doctorId) || $doctorId === '') {
            return [];
        }

        return DB::table('doctor_occupancy_blocks')
            ->where('provider_id', $providerId)
            ->where('doctor_profile_id', $doctorId)
            ->where('status', 'active')
            ->where('occupied_start', '<', $toUtc->utc()->toDateTimeString())
            ->where('occupied_end', '>', $fromUtc->utc()->toDateTimeString())
            ->get(['occupied_start', 'occupied_end'])
            ->map(static function (object $row): array {
                /** @var array<string, mixed> $data */
                $data = (array) $row;

                return [
                    'start' => CarbonImmutable::parse((string) $data['occupied_start'], 'UTC'),
                    'end' => CarbonImmutable::parse((string) $data['occupied_end'], 'UTC'),
                ];
            })
            ->all();
    }

    /**
     * The local days that have already taken as many visits as the day allows.
     *
     * The number is the day's own, written on the rule that says when that day is worked,
     * and a day that names none falls back to the doctor's cap. A day's own number counts
     * the visits in this branch, because a doctor working in two places has a separate day
     * in each; the doctor's cap is his wherever he is.
     *
     * @return array<string, true>
     */
    private function daysAtCap(
        string $providerId,
        string $doctorId,
        string $offeringId,
        string $branchId,
        string $timezone,
        CarbonImmutable $fromUtc,
        CarbonImmutable $toUtc
    ): array {
        $booked = DB::table('appointments')
            ->where('provider_id', $providerId)
            ->where('doctor_profile_id', $doctorId)
            ->whereIn('status', self::LIVE_APPOINTMENT_STATUSES)
            ->where('starts_at', '>=', $fromUtc->utc()->toDateTimeString())
            ->where('starts_at', '<=', $toUtc->utc()->toDateTimeString())
            ->get(['starts_at', 'branch_id']);

        if ($booked->isEmpty()) {
            return [];
        }

        // The day the cap is measured in is the branch's day, the same one the booking
        // path uses when it refuses the visit.
        $branchTimezone = BranchTime::timezone($providerId, $branchId);
        $zone = $branchTimezone !== '' ? $branchTimezone : $timezone;

        $everywhere = [];
        $here = [];

        foreach ($booked as $row) {
            /** @var array<string, mixed> $appointment */
            $appointment = (array) $row;
            $day = CarbonImmutable::parse((string) $appointment['starts_at'], 'UTC')->setTimezone($zone)->format('Y-m-d');

            $everywhere[$day] = ($everywhere[$day] ?? 0) + 1;

            if ((string) ($appointment['branch_id'] ?? '') === $branchId) {
                $here[$day] = ($here[$day] ?? 0) + 1;
            }
        }

        $limits = app(DayLimit::class);
        $full = [];

        foreach ($everywhere as $day => $count) {
            $weekday = CarbonImmutable::parse((string) $day, $zone)->dayOfWeek;
            $limit = $limits->for($providerId, $doctorId, $offeringId, $branchId, $weekday);

            if ($limit === null) {
                continue;
            }

            $taken = $limit['per_branch'] ? ($here[$day] ?? 0) : $count;

            if ($taken >= $limit['limit']) {
                $full[$day] = true;
            }
        }

        return $full;
    }

    /**
     * The slots a patient must not be offered, with the reason: a time somebody holds
     * or has booked, a slot closed by hand, and a time the doctor's leave covers. The
     * booking screen draws these darkened, so a day reads as busy instead of empty.
     *
     * @return Collection<int, array{id: string, starts_at: string, ends_at: string, state: string}>
     */
    public function takenFor(
        string $providerId,
        string $offeringId,
        CarbonImmutable $fromUtc,
        CarbonImmutable $toUtc
    ): Collection {
        // The doctor's taken cells, whichever service they came from: a filling at 09:00
        // takes the cleaning's 09:30 with it. They are this branch's cells: a visit the
        // doctor is giving at another branch is that branch's taken time, and showing it
        // here locks an hour he is free for at this one.
        $offering = DB::table('doctor_service_branches')
            ->where('provider_id', $providerId)
            ->where('id', $offeringId)
            ->first(['doctor_profile_id', 'branch_id']);

        $doctorId = (string) ($offering->doctor_profile_id ?? '');
        $branchId = (string) ($offering->branch_id ?? '');

        return DB::table('appointment_slots as slots')
            ->where('slots.provider_id', $providerId)
            ->when(
                $branchId !== '',
                static fn ($slots) => $slots->where('slots.branch_id', $branchId),
            )
            ->where(function ($doctor) use ($doctorId, $offeringId): void {
                $doctor->where('slots.doctor_profile_id', $doctorId)
                    ->orWhere(function ($legacy) use ($offeringId): void {
                        $legacy->whereNull('slots.doctor_profile_id')->where('slots.offering_id', $offeringId);
                    });
            })
            ->where('slots.starts_at', '>', CarbonImmutable::now('UTC')->toDateTimeString())
            ->whereBetween('slots.starts_at', [$fromUtc->utc()->toDateTimeString(), $toUtc->utc()->toDateTimeString()])
            ->where(function ($query): void {
                $query->whereIn('slots.status', ['held', 'booked', 'blocked'])
                    ->orWhereExists(function ($sub): void {
                        $sub->select(DB::raw('1'))
                            ->from('appointment_reservations as reservations')
                            ->whereColumn('reservations.slot_id', 'slots.id')
                            ->whereIn('reservations.state', CapacityRelease::BLOCKING_STATES)
                            ->where(function ($deadline): void {
                                // A confirmed booking has no deadline; a hold does, and an
                                // expired one has stopped holding anything.
                                $deadline->where('reservations.state', 'confirmed')
                                    ->orWhere(function ($waiting): void {
                                        $waiting->whereIn('reservations.state', CapacityRelease::HOLDING_STATES)
                                            ->where(function ($expiry): void {
                                                $expiry->whereNull('reservations.expires_at')
                                                    ->orWhere('reservations.expires_at', '>', CarbonImmutable::now('UTC')->toDateTimeString());
                                            });
                                    });
                            });
                    });
            })
            ->orderBy('slots.starts_at')
            ->get()
            // The same instant once per service it was generated for: a busy time is
            // busy, and the screen draws it once.
            ->unique(static fn (object $row): string => (string) ((array) $row)['starts_at'])
            ->map(static function (object $row): array {
                /** @var array<string, mixed> $slot */
                $slot = (array) $row;

                return [
                    'id' => (string) $slot['id'],
                    'starts_at' => (string) $slot['starts_at'],
                    'ends_at' => (string) $slot['ends_at'],
                    'state' => $slot['status'] === 'blocked' ? 'closed' : 'booked',
                ];
            });
    }
}
