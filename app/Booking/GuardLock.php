<?php

declare(strict_types=1);

namespace App\Booking;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The serialization point for every write that consumes doctor time.
 *
 * A guard row is keyed by (doctor_profile_id, service_date), where the date is the
 * UTC date of an instant and never a local one. Booking, reschedule, cancellation
 * and the expiry sweep all lock the guard rows they touch, and they always lock
 * them in the same order, so writers queue instead of racing and two writers that
 * touch the same pair of dates can never take them in opposite order and deadlock.
 *
 * A timezone-free key is what makes the lock correct across branches: two
 * overlapping appointments in two branches in two timezones can fall on different
 * local days, but they can never fall on different UTC dates at both ends, so they
 * always share a guard row. A local day stays the right unit for the daily limit
 * and the reports, and the wrong one for serialization.
 */
final class GuardLock
{
    /**
     * Lock the guard row for each doctor/date pair, in one deterministic order.
     *
     * @param  list<array{doctor: string, date: string}>  $keys
     */
    public static function lock(array $keys): void
    {
        $sorted = [];

        foreach ($keys as $key) {
            $sorted[$key['doctor'].'|'.$key['date']] = $key;
        }

        ksort($sorted);

        foreach ($sorted as $key) {
            DB::table('doctor_schedule_guards')->insertOrIgnore([
                'doctor_profile_id' => $key['doctor'],
                'service_date' => $key['date'],
                'created_at' => now(),
            ]);

            DB::table('doctor_schedule_guards')
                ->where('doctor_profile_id', $key['doctor'])
                ->where('service_date', $key['date'])
                ->lockForUpdate()
                ->first();
        }
    }

    /**
     * The UTC dates an interval touches, its start and its end.
     *
     * @return list<string>
     */
    public static function datesFor(CarbonImmutable $start, CarbonImmutable $end): array
    {
        return array_values(array_unique([
            $start->utc()->toDateString(),
            $end->utc()->toDateString(),
        ]));
    }

    /**
     * Lock every guard row an interval needs, for one doctor.
     */
    public static function lockInterval(string $doctorId, CarbonImmutable $start, CarbonImmutable $end): void
    {
        self::lock(array_map(
            static fn (string $date): array => ['doctor' => $doctorId, 'date' => $date],
            self::datesFor($start, $end),
        ));
    }

    /**
     * Lock every guard row a whole window touches, one per UTC date in it.
     *
     * `lockInterval` is enough for an appointment, which touches at most two dates. A
     * leave spans days and has to exclude every booking inside it, so it locks each of
     * them, in the same sorted order as every other writer.
     */
    public static function lockRange(string $doctorId, CarbonImmutable $start, CarbonImmutable $end): void
    {
        $dates = [];
        $cursor = $start->utc()->startOfDay();
        $last = $end->utc()->startOfDay();

        while ($cursor->lessThanOrEqualTo($last)) {
            $dates[] = $cursor->toDateString();
            $cursor = $cursor->addDay();
        }

        self::lock(array_map(
            static fn (string $date): array => ['doctor' => $doctorId, 'date' => $date],
            $dates,
        ));
    }

    /**
     * The branch-local calendar day an instant belongs to, for the daily limit and
     * the reports. Never for a lock key.
     */
    public static function serviceDate(CarbonImmutable $instant, string $timezone): string
    {
        return $instant->setTimezone($timezone)->toDateString();
    }
}
