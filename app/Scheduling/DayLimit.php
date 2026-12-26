<?php

declare(strict_types=1);

namespace App\Scheduling;

use Illuminate\Support\Facades\DB;

/**
 * How many visits a doctor takes on one day.
 *
 * The number belongs to a day of his week in a branch: Saturday 15, Sunday 20, Friday 12.
 * A day that names no number falls back to the doctor's own cap, and a doctor with neither
 * takes as many as the branch's hours allow.
 *
 * The answer says where the number came from, because it decides what is counted: a day's
 * own number counts the visits in that branch, since a doctor working in two places has a
 * separate day in each; the doctor's own cap is his, wherever he is.
 */
final class DayLimit
{
    /**
     * @return array{limit: int, per_branch: bool}|null
     */
    public function for(
        string $providerId,
        string $doctorProfileId,
        ?string $offeringId,
        string $branchId,
        int $weekday,
    ): ?array {
        if ($doctorProfileId === '') {
            return null;
        }

        $week = DoctorWeekScope::published($providerId, $doctorProfileId, $offeringId, $branchId);

        if ($week !== null) {
            // A day may be written as more than one window - a morning and an evening -
            // and each window takes the visits it names. The day is their sum.
            $named = DB::table('doctor_schedule_rules')
                ->where('provider_id', $providerId)
                ->where('schedule_id', (string) $week['id'])
                ->where('weekday', $weekday)
                ->whereNotNull('max_appointments')
                ->pluck('max_appointments');

            if ($named->isNotEmpty()) {
                $sum = 0;

                foreach ($named as $value) {
                    $sum += (int) $value;
                }

                return ['limit' => $sum, 'per_branch' => true];
            }
        }

        $own = DB::table('doctor_profiles')
            ->where('id', $doctorProfileId)
            ->value('daily_appointment_limit');

        if ($own === null || (int) $own <= 0) {
            return null;
        }

        return ['limit' => (int) $own, 'per_branch' => false];
    }
}
