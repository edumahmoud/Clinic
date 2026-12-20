<?php

declare(strict_types=1);

namespace App\Scheduling;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * How long a visit is, decided in one place, and said out loud.
 *
 * Four numbers can answer the question, and the screen may not guess which one is in
 * force: the rule for that weekday, the doctor's own consultation length, the offering's,
 * and the deployment's default. The order is fixed here — rule, then doctor, then
 * offering, then default — and `resolve()` returns which one answered, so the editor can
 * name the source beside the number instead of leaving the person to work it out.
 */
final class VisitDuration
{
    public const FROM_RULE = 'rule';

    public const FROM_DOCTOR = 'doctor';

    public const FROM_OFFERING = 'offering';

    public const FROM_DEFAULT = 'default';

    /**
     * The length of a visit, and where that length came from.
     *
     * @return array{minutes: int, source: string}
     */
    public function resolve(string $doctorProfileId, mixed $offeringDuration, mixed $ruleDuration = null): array
    {
        $candidates = [
            self::FROM_RULE => $ruleDuration,
            self::FROM_DOCTOR => $doctorProfileId === ''
                ? null
                : DB::table('doctor_profiles')
                    ->where('id', $doctorProfileId)
                    ->value('consultation_duration_minutes'),
            self::FROM_OFFERING => $offeringDuration,
            self::FROM_DEFAULT => config('clinic.default_visit_minutes', 30),
        ];

        foreach ($candidates as $source => $value) {
            if ($value === null || $value === '') {
                continue;
            }

            return ['minutes' => max(5, (int) $value), 'source' => $source];
        }

        return ['minutes' => 30, 'source' => self::FROM_DEFAULT];
    }

    public function forOffering(string $doctorProfileId, mixed $offeringDuration): int
    {
        return $this->resolve($doctorProfileId, $offeringDuration)['minutes'];
    }

    /**
     * The length of the visit booked at a given start, on the rule that owns that day.
     *
     * @return array{minutes: int, source: string}
     */
    public function forVisit(string $providerId, string $offeringId, string $doctorProfileId, string $startsAt): array
    {
        $offeringDuration = DB::table('doctor_service_branches')
            ->where('provider_id', $providerId)
            ->where('id', $offeringId)
            ->value('duration_minutes');

        $ruleDuration = $this->ruleDurationFor($providerId, $offeringId, $startsAt);

        return $this->resolve($doctorProfileId, $offeringDuration, $ruleDuration);
    }

    /**
     * What the day's own rule says, when it says anything.
     */
    public function ruleDurationFor(string $providerId, string $offeringId, string $startsAt): ?int
    {
        $scheduleId = DB::table('doctor_schedules')
            ->where('provider_id', $providerId)
            ->where('offering_id', $offeringId)
            ->where('status', 'published')
            ->orderByDesc('schedule_version')
            ->value('id');

        if (! is_string($scheduleId)) {
            return null;
        }

        $timezone = DB::table('doctor_service_branches as o')
            ->leftJoin('branches as b', 'b.id', '=', 'o.branch_id')
            ->where('o.provider_id', $providerId)
            ->where('o.id', $offeringId)
            ->value('b.timezone');

        $local = CarbonImmutable::parse($startsAt, 'UTC')
            ->setTimezone(is_string($timezone) && $timezone !== '' ? $timezone : 'Africa/Cairo');

        $duration = DB::table('doctor_schedule_rules')
            ->where('provider_id', $providerId)
            ->where('schedule_id', $scheduleId)
            ->where('weekday', $local->dayOfWeek)
            ->value('duration_minutes');

        return $duration === null ? null : (int) $duration;
    }
}
