<?php

declare(strict_types=1);

namespace App\Scheduling;

use Illuminate\Support\Facades\DB;

/**
 * How long a visit is, decided in one place.
 *
 * The doctor sets their own consultation length, and that is the source: the slots a
 * patient books and the length the appointment records must be the same number, or a
 * 20-minute doctor books 30-minute visits. The service's own duration is the fallback
 * for a doctor who has not set one, and the deployment's configured default is the last
 * resort.
 */
final class VisitDuration
{
    public function forOffering(string $doctorProfileId, mixed $offeringDuration): int
    {
        $doctor = $doctorProfileId === ''
            ? null
            : DB::table('doctor_profiles')
                ->where('id', $doctorProfileId)
                ->value('consultation_duration_minutes');

        $minutes = $doctor ?? $offeringDuration ?? config('clinic.default_visit_minutes', 30);

        return max(5, (int) $minutes);
    }
}
