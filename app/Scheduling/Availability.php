<?php

declare(strict_types=1);

namespace App\Scheduling;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Reads bookable availability for one offering in one time window.
 *
 * One query, no per-slot lookups: the slots are filtered by status and by the
 * absence of a live reservation in a single statement, so a hundred slots cost the
 * same as one. Times are returned in UTC; the caller formats them in the branch
 * timezone for display.
 */
final class Availability
{
    /**
     * @return Collection<int, array{id: string, starts_at: string, ends_at: string}>
     */
    public function forOffering(
        string $providerId,
        string $offeringId,
        CarbonImmutable $fromUtc,
        CarbonImmutable $toUtc
    ): Collection {
        return DB::table('appointment_slots as slots')
            ->where('slots.provider_id', $providerId)
            ->where('slots.offering_id', $offeringId)
            ->where('slots.status', 'open')
            // A slot belongs to one schedule version, and only the published version is
            // the doctor's current working week. A retired version's slots are history.
            ->whereExists(function ($query): void {
                $query->select(DB::raw('1'))
                    ->from('doctor_schedules as current')
                    ->whereColumn('current.provider_id', 'slots.provider_id')
                    ->whereColumn('current.offering_id', 'slots.offering_id')
                    ->whereColumn('current.schedule_version', 'slots.schedule_version')
                    ->where('current.status', 'published');
            })
            // A time the clock has passed is not for sale: the app must never draw
            // yesterday's hour as bookable because the row still says "open".
            ->where('slots.starts_at', '>', CarbonImmutable::now('UTC')->toDateTimeString())
            ->whereBetween('slots.starts_at', [$fromUtc->utc()->toDateTimeString(), $toUtc->utc()->toDateTimeString()])
            ->whereNotExists(function ($query): void {
                $query->select(DB::raw('1'))
                    ->from('appointment_reservations as reservations')
                    ->whereColumn('reservations.slot_id', 'slots.id')
                    ->whereIn('reservations.state', ['active_hold', 'active_approval_request', 'confirmed']);
            })
            // A leave, closure or holiday blocks the slot even when nothing is booked
            // in it: the doctor is not working, so the slot is not bookable.
            ->whereNotExists(function ($query): void {
                $query->select(DB::raw('1'))
                    ->from('schedule_exceptions as ex')
                    ->join('doctor_schedules as sch', function ($join): void {
                        $join->on('sch.id', '=', 'ex.schedule_id')
                            ->on('sch.provider_id', '=', 'ex.provider_id');
                    })
                    ->whereColumn('sch.offering_id', 'slots.offering_id')
                    ->whereColumn('sch.schedule_version', 'slots.schedule_version')
                    ->where('ex.approval_state', 'approved')
                    ->whereIn('ex.exception_type', ['leave', 'closure', 'holiday'])
                    ->whereColumn('ex.starts_at', '<', 'slots.ends_at')
                    ->whereColumn('ex.ends_at', '>', 'slots.starts_at');
            })
            ->orderBy('slots.starts_at')
            ->get()
            ->map(fn (object $row): array => [
                'id' => (string) ((array) $row)['id'],
                'starts_at' => (string) ((array) $row)['starts_at'],
                'ends_at' => (string) ((array) $row)['ends_at'],
            ]);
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
        return DB::table('appointment_slots as slots')
            ->where('slots.provider_id', $providerId)
            ->where('slots.offering_id', $offeringId)
            ->where('slots.starts_at', '>', CarbonImmutable::now('UTC')->toDateTimeString())
            ->whereBetween('slots.starts_at', [$fromUtc->utc()->toDateTimeString(), $toUtc->utc()->toDateTimeString()])
            ->where(function ($query): void {
                $query->whereIn('slots.status', ['held', 'booked', 'blocked'])
                    ->orWhereExists(function ($sub): void {
                        $sub->select(DB::raw('1'))
                            ->from('appointment_reservations as reservations')
                            ->whereColumn('reservations.slot_id', 'slots.id')
                            ->whereIn('reservations.state', ['active_hold', 'active_approval_request', 'confirmed']);
                    });
            })
            ->orderBy('slots.starts_at')
            ->get()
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
