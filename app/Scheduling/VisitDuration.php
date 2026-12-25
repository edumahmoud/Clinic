<?php

declare(strict_types=1);

namespace App\Scheduling;

use Illuminate\Support\Facades\DB;

/**
 * How long a visit is, decided in one place, and where that number came from.
 *
 * Four places can say it, and the order is deliberate: the rule for that weekday (a
 * clinic that cuts Wednesday differently), then the doctor's own consultation length,
 * then the service's duration, then the deployment's default. The slots a patient books
 * and the length the appointment records are the same number, or a 20-minute doctor books
 * 30-minute visits.
 *
 * resolve() returns the source with the number because a screen that shows only the
 * minutes hides the decision: a manager looking at "30" cannot tell whether the doctor
 * set it, the service did, or nobody did and the config answered.
 */
final class VisitDuration
{
    /**
     * @return array{minutes: int, source: 'rule'|'doctor'|'service'|'default'}
     */
    public function resolve(string $doctorProfileId, mixed $offeringDuration, ?int $ruleDuration = null): array
    {
        if ($ruleDuration !== null) {
            return ['minutes' => max(5, $ruleDuration), 'source' => 'rule'];
        }

        $doctor = $doctorProfileId === ''
            ? null
            : DB::table('doctor_profiles')
                ->where('id', $doctorProfileId)
                ->value('consultation_duration_minutes');

        if ($doctor !== null) {
            return ['minutes' => max(5, (int) $doctor), 'source' => 'doctor'];
        }

        if ($offeringDuration !== null) {
            return ['minutes' => max(5, (int) $offeringDuration), 'source' => 'service'];
        }

        return ['minutes' => max(5, (int) config('clinic.default_visit_minutes', 30)), 'source' => 'default'];
    }

    /**
     * How long a visit at this service is.
     *
     * The service decides, because a 60-minute filling is 60 minutes whatever the doctor's
     * usual consultation is. The doctor's own length is the fallback for a service that
     * does not say, then the deployment's default: a week is one grid for the doctor, and
     * each service takes the time it actually needs out of it.
     *
     * @return array{minutes: int, source: 'rule'|'service'|'doctor'|'default'}
     */
    public function forService(string $doctorProfileId, mixed $offeringDuration, ?int $ruleDuration = null): array
    {
        if ($ruleDuration !== null) {
            return ['minutes' => max(5, $ruleDuration), 'source' => 'rule'];
        }

        if ($offeringDuration !== null) {
            return ['minutes' => max(5, (int) $offeringDuration), 'source' => 'service'];
        }

        $doctor = $doctorProfileId === ''
            ? null
            : DB::table('doctor_profiles')
                ->where('id', $doctorProfileId)
                ->value('consultation_duration_minutes');

        if ($doctor !== null) {
            return ['minutes' => max(5, (int) $doctor), 'source' => 'doctor'];
        }

        return ['minutes' => max(5, (int) config('clinic.default_visit_minutes', 30)), 'source' => 'default'];
    }

    /**
     * The length of a visit at this offering, ignoring the weekday.
     */
    public function forOffering(string $doctorProfileId, mixed $offeringDuration): int
    {
        return $this->resolve($doctorProfileId, $offeringDuration)['minutes'];
    }
}
