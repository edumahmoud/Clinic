<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Scheduling\VisitDuration;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * A doctor's published schedules, with their weekly rules.
 *
 * Only published versions are visible: a draft is an internal working copy and
 * says nothing about when a patient can be seen.
 */
final class ScheduleController extends Controller
{
    public function show(string $provider, string $doctor): JsonResponse
    {
        $schedules = DB::table('doctor_schedules as schedules')
            ->join('doctor_service_branches as offerings', function ($join): void {
                $join->on('offerings.id', '=', 'schedules.offering_id')
                    ->on('offerings.provider_id', '=', 'schedules.provider_id');
            })
            ->where('schedules.provider_id', $provider)
            ->where('offerings.doctor_profile_id', $doctor)
            ->where('schedules.status', 'published')
            ->orderBy('schedules.offering_id')
            ->orderByDesc('schedules.schedule_version')
            ->get([
                'schedules.id',
                'schedules.offering_id',
                'schedules.schedule_version',
                'schedules.timezone',
                'schedules.effective_from',
                'schedules.effective_to',
            ]);

        $scheduleIds = $schedules->map(static fn (object $row): string => (string) ((array) $row)['id'])->all();

        $rules = $scheduleIds === []
            ? collect()
            : DB::table('doctor_schedule_rules')
                ->where('provider_id', $provider)
                ->whereIn('schedule_id', $scheduleIds)
                ->orderBy('weekday')
                ->orderBy('local_start')
                ->get();

        // The length each day is cut at, and which setting decided it. The rule's own
        // number comes first, then the doctor's consultation length, then the service's,
        // then the deployment's default: the screen shows the number and its source so
        // nobody has to guess which one to change.
        $offeringDurations = $schedules->isEmpty()
            ? []
            : DB::table('doctor_service_branches')
                ->where('provider_id', $provider)
                ->whereIn('id', $schedules->map(static fn (object $row): string => (string) ((array) $row)['offering_id'])->all())
                ->pluck('duration_minutes', 'id')
                ->all();

        return response()->json([
            'doctor_profile_id' => $doctor,
            'schedules' => $schedules->map(static function (object $row) use ($rules, $doctor, $offeringDurations): array {
                /** @var array<string, mixed> $schedule */
                $schedule = (array) $row;

                $own = $rules
                    ->filter(static fn (object $rule): bool => ((array) $rule)['schedule_id'] === $schedule['id'])
                    ->map(static function (object $rule) use ($doctor, $offeringDurations, $schedule): array {
                        /** @var array<string, mixed> $row */
                        $row = (array) $rule;

                        $offeringDuration = $offeringDurations[(string) $schedule['offering_id']] ?? null;
                        $ruleDuration = $row['duration_minutes'] === null ? null : (int) $row['duration_minutes'];
                        $resolved = app(VisitDuration::class)->resolve($doctor, $offeringDuration, $ruleDuration);

                        return [
                            'weekday' => (int) $row['weekday'],
                            'local_start' => (string) $row['local_start'],
                            'local_end' => (string) $row['local_end'],
                            'break_start' => $row['break_start'] === null ? null : (string) $row['break_start'],
                            'break_end' => $row['break_end'] === null ? null : (string) $row['break_end'],
                            'duration_minutes' => $ruleDuration,
                            'visit_minutes' => $resolved['minutes'],
                            'visit_source' => $resolved['source'],
                        ];
                    })
                    ->values()
                    ->all();

                return [
                    'id' => (string) $schedule['id'],
                    'offering_id' => (string) $schedule['offering_id'],
                    'schedule_version' => (int) $schedule['schedule_version'],
                    'timezone' => (string) $schedule['timezone'],
                    'rules' => $own,
                ];
            })->values()->all(),
        ]);
    }
}
