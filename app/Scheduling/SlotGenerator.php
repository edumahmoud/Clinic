<?php

declare(strict_types=1);

namespace App\Scheduling;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Materialises appointment slots from a published schedule version.
 *
 * Time is stored in UTC (`DATETIME(6)`), and the schedule is expressed in the
 * branch's IANA timezone. Generation walks the calendar in local wall-clock time
 * and converts each slot start to UTC, so a 09:00 consultation stays 09:00 for the
 * patient across a daylight-saving change while its UTC instant moves.
 *
 * A rule's break is part of the window it came with: a candidate whose interval
 * overlaps the break is not generated at all.
 *
 * Generation is idempotent: rows are written with an upsert on the natural key
 * (provider, offering, schedule version, start instant), so running it twice
 * updates the same rows instead of duplicating them.
 */
final class SlotGenerator
{
    /**
     * How many visits a day's window yields at a given visit length.
     *
     * This is the generator's own arithmetic — the same step, the same break that is a
     * hole in the window rather than a separate exception — so the number a manager sees
     * before saving is the number the week will actually hold.
     */
    public static function countForDay(
        string $start,
        string $end,
        ?string $breakStart,
        ?string $breakEnd,
        int $durationMinutes,
    ): int {
        $duration = max(5, $durationMinutes);
        $open = self::minutesOfDay($start);
        $close = self::minutesOfDay($end);

        if ($close <= $open) {
            return 0;
        }

        $breakFrom = $breakStart === null ? null : self::minutesOfDay($breakStart);
        $breakTo = $breakEnd === null ? null : self::minutesOfDay($breakEnd);

        $count = 0;

        for ($at = $open; $at + $duration <= $close; $at += $duration) {
            if ($breakFrom !== null && $breakTo !== null
                && $at < $breakTo && $at + $duration > $breakFrom) {
                continue;
            }

            $count++;
        }

        return $count;
    }

    private static function minutesOfDay(string $time): int
    {
        $parts = explode(':', $time);

        // A validated time always has both halves; only the minute keeps a fallback, for a
        // value that reaches this from a row rather than from the form.
        return ((int) $parts[0] * 60) + (int) ($parts[1] ?? 0);
    }

    /**
     * @return int number of slots written or refreshed
     */
    public function generate(
        string $providerId,
        string $offeringId,
        int $scheduleVersion,
        string $branchId,
        CarbonImmutable $fromDate,
        CarbonImmutable $toDate
    ): int {
        $offering = DB::table('doctor_service_branches')
            ->where('provider_id', $providerId)
            ->where('id', $offeringId)
            ->first();

        if ($offering === null) {
            return 0;
        }

        /** @var array<string, mixed> $offeringRow */
        $offeringRow = (array) $offering;

        // The week is the doctor's in this branch, and the offering is only what a slot is
        // sold as: a week published for him without a service fills the services he takes
        // on here, and his week in another branch fills nothing here.
        $schedule = DoctorWeekScope::inBranch(
            $providerId,
            (string) ($offeringRow['doctor_profile_id'] ?? ''),
            $offeringId,
            $branchId,
        )
            ->where('schedule_version', $scheduleVersion)
            ->where('status', 'published')
            ->first();

        if ($schedule === null) {
            return 0;
        }

        /** @var array<string, mixed> $scheduleRow */
        $scheduleRow = (array) $schedule;
        $timezone = (string) ($scheduleRow['timezone'] ?? 'Africa/Cairo');
        $scheduleId = (string) $scheduleRow['id'];

        // One grid for the doctor, not one per service: the week is his, and each service
        // takes the time it needs out of it. The cells are cut at his shortest service, so
        // a 30-minute cleaning can start on the half hour and a 60-minute filling takes two
        // cells; a rule that names its own length for a weekday still cuts that day itself.
        $doctorId = (string) ($offeringRow['doctor_profile_id'] ?? '');

        $offeringDuration = $this->shortestService($providerId, $doctorId, $offeringRow);

        $rules = DB::table('doctor_schedule_rules')
            ->where('provider_id', $providerId)
            ->where('schedule_id', $scheduleId)
            ->get();

        if ($rules->isEmpty()) {
            return 0;
        }

        $exceptions = $this->exceptions($providerId, $scheduleId);
        $occupancy = $this->occupancy($doctorId);

        // When the clinic is open, which is not the same fact as when the doctor works:
        // a doctor scheduled until 20:00 in a branch that shuts at 17:00 offers nothing
        // after five, and a branch shut on Friday offers no Friday at all.
        $openingWeek = OpeningHours::forBranch($providerId, $branchId);

        $rows = [];
        $now = CarbonImmutable::now('UTC');

        for ($date = $fromDate->startOfDay(); $date->lessThanOrEqualTo($toDate); $date = $date->addDay()) {
            $localDate = $date->setTimezone($timezone)->startOfDay();

            foreach ($rules as $rule) {
                /** @var array<string, mixed> $ruleRow */
                $ruleRow = (array) $rule;
                if ((int) $ruleRow['weekday'] !== $localDate->dayOfWeek) {
                    continue;
                }

                $windowStart = $this->atLocalTime($localDate, (string) $ruleRow['local_start'], $timezone);
                $windowEnd = $this->atLocalTime($localDate, (string) $ruleRow['local_end'], $timezone);

                // The rule's own break is a hole in the window, not a separate exception:
                // a 09:00-17:00 rule with a 13:00-14:00 break must not produce 13:00 or 13:30.
                $breakStart = ($ruleRow['break_start'] ?? null) === null
                    ? null
                    : $this->atLocalTime($localDate, (string) $ruleRow['break_start'], $timezone);
                $breakEnd = ($ruleRow['break_end'] ?? null) === null
                    ? null
                    : $this->atLocalTime($localDate, (string) $ruleRow['break_end'], $timezone);

                // The rule's own number wins for this day: a Wednesday of fillings is
                // not a Wednesday of examinations.
                $ruleDuration = ($ruleRow['duration_minutes'] ?? null) === null
                    ? null
                    : (int) $ruleRow['duration_minutes'];

                $duration = $ruleDuration === null
                    ? $offeringDuration
                    : app(VisitDuration::class)->forService($doctorId, $offeringRow['duration_minutes'] ?? null, $ruleDuration)['minutes'];

                for ($start = $windowStart; $start->addMinutes($duration)->lessThanOrEqualTo($windowEnd); $start = $start->addMinutes($duration)) {
                    $end = $start->addMinutes($duration);

                    if ($end->lessThanOrEqualTo($now)) {
                        continue;
                    }

                    if ($breakStart !== null && $breakEnd !== null
                        && $start->lessThan($breakEnd) && $end->greaterThan($breakStart)) {
                        continue;
                    }

                    if ($this->overlaps($start, $end, $exceptions) || $this->overlaps($start, $end, $occupancy)) {
                        continue;
                    }

                    // Inside the clinic's hours for that weekday, in the branch's own
                    // clock. A week the clinic has not written down does not restrict.
                    if (! OpeningHours::allows(
                        $openingWeek,
                        $start->setTimezone($timezone),
                        $end->setTimezone($timezone),
                    )) {
                        continue;
                    }

                    $rows[] = [
                        'id' => (string) Str::uuid(),
                        'provider_id' => $providerId,
                        'branch_id' => $branchId,
                        'offering_id' => $offeringId,
                        // The week belongs to the doctor: the offering is how this grid was
                        // reached, not who it belongs to.
                        'doctor_profile_id' => $doctorId,
                        'schedule_version' => $scheduleVersion,
                        'starts_at' => $start->utc()->toDateTimeString(),
                        'ends_at' => $end->utc()->toDateTimeString(),
                        'capacity' => 1,
                        'status' => 'open',
                        'generation_run_id' => null,
                        'created_at' => $now->toDateTimeString(),
                        'updated_at' => $now->toDateTimeString(),
                    ];
                }
            }
        }

        if ($rows === []) {
            return 0;
        }

        // Upsert on the natural key: the primary key stays stable for existing
        // slots, so a re-run refreshes instead of duplicating.
        // `status` is deliberately not in the update list: regenerating a week must not
        // reopen a slot that is held, booked or cancelled. Only the window is refreshed.
        DB::table('appointment_slots')->upsert(
            $rows,
            ['provider_id', 'offering_id', 'schedule_version', 'starts_at'],
            ['ends_at', 'updated_at']
        );

        return count($rows);
    }

    /**
     * The cell length for this doctor's grid: his shortest service.
     *
     * A grid cut at the longest service cannot offer a short one at every start it could
     * take; cut at the shortest, every service fits and the long ones simply occupy more
     * cells. The offering in hand is included, so a doctor whose other services are longer
     * still gets a grid for this one.
     *
     * @param  array<string, mixed>  $offeringRow
     */
    private function shortestService(string $providerId, string $doctorId, array $offeringRow): int
    {
        // The doctor's own consultation length is the natural granularity when he has set
        // one: it is the unit his week has always been cut in, and a service longer than it
        // simply takes more cells. Only a doctor who has not set one falls back to the
        // shortest service he offers.
        if ($doctorId !== '') {
            $consultation = DB::table('doctor_profiles')
                ->where('id', $doctorId)
                ->value('consultation_duration_minutes');

            if ($consultation !== null && (int) $consultation >= 5) {
                return (int) $consultation;
            }
        }

        $durations = [$this->serviceMinutes($doctorId, $offeringRow['duration_minutes'] ?? null)];

        if ($doctorId !== '') {
            $others = DB::table('doctor_service_branches')
                ->where('provider_id', $providerId)
                ->where('doctor_profile_id', $doctorId)
                ->where('status', 'active')
                ->pluck('duration_minutes')
                ->all();

            foreach ($others as $minutes) {
                $durations[] = $this->serviceMinutes($doctorId, $minutes);
            }
        }

        return max(5, min($durations));
    }

    private function serviceMinutes(string $doctorId, mixed $offeringDuration): int
    {
        return app(VisitDuration::class)->forService($doctorId, $offeringDuration)['minutes'];
    }

    private function atLocalTime(CarbonImmutable $localDate, string $time, string $timezone): CarbonImmutable
    {
        [$hour, $minute] = array_map('intval', explode(':', substr($time, 0, 5)));

        return $localDate->setTimezone($timezone)->setTime($hour, $minute);
    }

    /**
     * @return array<int, array{start: string, end: string}>
     */
    private function exceptions(string $providerId, string $scheduleId): array
    {
        return DB::table('schedule_exceptions')
            ->where('provider_id', $providerId)
            ->where('schedule_id', $scheduleId)
            ->where('approval_state', '!=', 'rejected')
            ->get()
            ->map(fn (object $row): array => [
                'start' => (string) ((array) $row)['starts_at'],
                'end' => (string) ((array) $row)['ends_at'],
            ])
            ->all();
    }

    /**
     * @return array<int, array{start: string, end: string}>
     */
    private function occupancy(string $doctorProfileId): array
    {
        return DB::table('doctor_occupancy_blocks')
            ->where('doctor_profile_id', $doctorProfileId)
            ->where('status', 'active')
            ->get()
            ->map(fn (object $row): array => [
                'start' => (string) ((array) $row)['occupied_start'],
                'end' => (string) ((array) $row)['occupied_end'],
            ])
            ->all();
    }

    /**
     * @param  array<int, array{start: string, end: string}>  $ranges
     */
    private function overlaps(CarbonImmutable $start, CarbonImmutable $end, array $ranges): bool
    {
        foreach ($ranges as $range) {
            $rangeStart = CarbonImmutable::parse($range['start'], 'UTC');
            $rangeEnd = CarbonImmutable::parse($range['end'], 'UTC');

            if ($start->lessThan($rangeEnd) && $end->greaterThan($rangeStart)) {
                return true;
            }
        }

        return false;
    }
}
