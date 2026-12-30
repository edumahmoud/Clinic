<?php

declare(strict_types=1);

namespace App\Notifications;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The reminder before a visit, sent once per visit and per interval.
 *
 * The interval comes from the centre's own settings, because a clinic that runs on
 * walk-ins and a clinic that books a month ahead do not want the same rhythm. Whatever
 * the rhythm, a patient hears each reminder once: the row in `appointment_reminders` is
 * written before the event is queued, and the unique key on it refuses the second
 * attempt even when the scheduler runs twice.
 */
final class AppointmentReminders
{
    /** What a centre gets before it has said otherwise: a day and two hours. */
    public const DEFAULT_HOURS = [24, 2];

    /**
     * What the last run saw, kept where an operator can read it.
     *
     * The scheduler runs this as a separate process with its output discarded, so a
     * run that found nothing and a run that died halfway look the same from outside.
     * One row in the shared cache tells them apart.
     */
    public const LAST_RUN_KEY = 'reminders:last-run';

    /**
     * Queue every reminder that has come due, and return what was sent.
     *
     * @return array<int, array{appointment: string, hours: int}>
     */
    public function sendDue(?CarbonImmutable $now = null): array
    {
        $now = ($now ?? CarbonImmutable::now('UTC'))->utc();
        $sent = [];
        $candidates = 0;

        try {
            return $this->run($now, $sent, $candidates);
        } catch (\Throwable $failure) {
            // The scheduler discards this command's output, so the failure is written
            // where the run's own record goes: a run that died says so, and says why.
            Cache::put(self::LAST_RUN_KEY, [
                'at' => $now->toIso8601String(),
                'phase' => 'error',
                'providers' => null,
                'candidates' => $candidates,
                'sent' => count($sent),
                'error' => $failure::class.': '.$failure->getMessage(),
            ], 3600);

            throw $failure;
        }
    }

    /**
     * @param  array<int, array{appointment: string, hours: int}>  $sent
     * @return array<int, array{appointment: string, hours: int}>
     */
    private function run(CarbonImmutable $now, array $sent, int $candidates): array
    {
        $providers = DB::table('providers')
            ->whereIn('status', ['active', 'pending'])
            ->get(['id', 'reminder_hours'])
            ->all();

        // Written before the loop and again after it: a row that says `start` and no
        // row that says `done` is a run that died, not a run that found nothing.
        Cache::put(self::LAST_RUN_KEY, [
            'at' => $now->toIso8601String(),
            'phase' => 'start',
            'providers' => count($providers),
        ], 3600);

        foreach ($providers as $provider) {
            /** @var array<string, mixed> $row */
            $row = (array) $provider;
            $providerId = (string) $row['id'];
            $hours = $this->hoursFor($row['reminder_hours'] ?? null);

            if ($hours === []) {
                continue;
            }

            sort($hours);
            $widest = (int) max($hours);

            $appointments = DB::table('appointments as a')
                ->leftJoin('branches as b', 'b.id', '=', 'a.branch_id')
                ->leftJoin('doctor_profiles as d', 'd.id', '=', 'a.doctor_profile_id')
                ->leftJoin('users as u', 'u.id', '=', 'd.user_id')
                ->leftJoin('patients as p', 'p.id', '=', 'a.patient_id')
                ->where('a.provider_id', $providerId)
                ->whereIn('a.status', ['confirmed', 'awaiting_payment', 'pending_approval'])
                ->where('a.starts_at', '>', $now->toDateTimeString())
                ->where('a.starts_at', '<=', $now->addHours($widest)->toDateTimeString())
                ->orderBy('a.starts_at')
                ->get([
                    'a.id',
                    'a.booking_reference',
                    'a.starts_at',
                    'a.ends_at',
                    'a.branch_id',
                    'a.doctor_profile_id',
                    'a.status',
                    'a.patient_id',
                    'b.name as branch_name',
                    'b.timezone as branch_timezone',
                    'u.name as doctor_name',
                    'p.display_name as patient_name',
                    'p.user_id as patient_user_id',
                ])
                ->all();

            $candidates += count($appointments);

            foreach ($appointments as $appointment) {
                /** @var array<string, mixed> $visit */
                $visit = (array) $appointment;
                $appointmentId = (string) $visit['id'];
                $userId = $visit['patient_user_id'] === null ? null : (string) $visit['patient_user_id'];

                if ($userId === null || $userId === '') {
                    continue;
                }

                $startsAtUtc = CarbonImmutable::parse((string) $visit['starts_at'], 'UTC');

                // One reminder per visit at a time: the tightest interval that has
                // already opened. A visit booked an hour ahead is not told twice that
                // it is a day away and two hours away.
                $due = null;

                foreach ($hours as $candidate) {
                    if ($startsAtUtc->lessThanOrEqualTo($now->addHours($candidate))) {
                        $due = $candidate;
                        break;
                    }
                }

                if ($due === null) {
                    continue;
                }

                $already = DB::table('appointment_reminders')
                    ->where('provider_id', $providerId)
                    ->where('appointment_id', $appointmentId)
                    ->exists();

                if ($already) {
                    continue;
                }

                // The unique key is the promise: a second run finds the row and stops.
                $claimed = DB::table('appointment_reminders')->insertOrIgnore([
                    'id' => (string) Str::uuid(),
                    'provider_id' => $providerId,
                    'appointment_id' => $appointmentId,
                    'hours_before' => $due,
                    'sent_at' => $now->toDateTimeString(),
                    'created_at' => $now->toDateTimeString(),
                ]);

                if ($claimed === 0) {
                    continue;
                }

                $timezone = is_string($visit['branch_timezone'] ?? null) ? (string) $visit['branch_timezone'] : 'Africa/Cairo';

                Outbox::record(
                    'appointment.reminder',
                    'appointment',
                    $appointmentId,
                    [
                        // The same shape every appointment event carries, so the app
                        // opens the visit from a reminder the way it does from a
                        // cancellation, plus what this event adds.
                        'appointment_id' => $appointmentId,
                        'booking_reference' => (string) $visit['booking_reference'],
                        'status' => (string) $visit['status'],
                        'starts_at' => $startsAtUtc->setTimezone($timezone)->toIso8601String(),
                        'ends_at' => CarbonImmutable::parse((string) $visit['ends_at'], 'UTC')->setTimezone($timezone)->toIso8601String(),
                        'branch_id' => (string) $visit['branch_id'],
                        'doctor_profile_id' => (string) $visit['doctor_profile_id'],
                        'hours_before' => $due,
                        'branch_name' => $visit['branch_name'] === null ? '' : (string) $visit['branch_name'],
                        'doctor_name' => $visit['doctor_name'] === null ? '' : (string) $visit['doctor_name'],
                        'patient_name' => $visit['patient_name'] === null ? '' : (string) $visit['patient_name'],
                        'branch_timezone' => $timezone,
                    ],
                    [$userId],
                    $providerId,
                );

                $sent[] = ['appointment' => $appointmentId, 'hours' => $due];
            }
        }

        Cache::put(self::LAST_RUN_KEY, [
            'at' => $now->toIso8601String(),
            'phase' => 'done',
            'providers' => count($providers),
            'candidates' => $candidates,
            'sent' => count($sent),
            'error' => null,
        ], 3600);

        return $sent;
    }

    /**
     * @return array<int, int>
     */
    private function hoursFor(mixed $stored): array
    {
        if ($stored === null || $stored === '') {
            return self::DEFAULT_HOURS;
        }

        $decoded = is_string($stored) ? json_decode($stored, true) : $stored;

        if (! is_array($decoded)) {
            return self::DEFAULT_HOURS;
        }

        $hours = [];

        foreach ($decoded as $value) {
            if (is_numeric($value) && (int) $value > 0) {
                $hours[] = (int) $value;
            }
        }

        return $hours === [] ? [] : array_values(array_unique($hours));
    }
}
