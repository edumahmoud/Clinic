<?php

declare(strict_types=1);

namespace App\Booking;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The serialization point for every write that consumes doctor time.
 *
 * A guard row is keyed by (doctor_profile_id, service_date). Booking, reschedule,
 * cancellation and the expiry sweep all lock the guard rows they touch, and they
 * always lock them in the same order, so writers queue instead of racing and two
 * writers that touch the same pair of dates can never take them in opposite
 * order and deadlock.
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
     * The service date an instant belongs to, in the branch's timezone.
     */
    public static function serviceDate(CarbonImmutable $instant, string $timezone): string
    {
        return $instant->setTimezone($timezone)->toDateString();
    }
}
