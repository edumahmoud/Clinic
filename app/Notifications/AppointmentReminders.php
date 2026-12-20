<?php

declare(strict_types=1);

namespace App\Notifications;

use Carbon\CarbonImmutable;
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
     * Queue every reminder that has come due, and return what was sent.
     *
     * @return array<int, array{appointment: string, hours: int}>
     */
    public function sendDue(?CarbonImmutable $now = null): array
    {
        $now = ($now ?? CarbonImmutable::now('UTC'))->utc();
        $sent = [];

        $providers = DB::table('providers')
            ->whereIn('status', ['active', 'pending'])
            ->get(['id', 'reminder_hours'])
            ->all();

        foreach ($providers as $provider) {
            /** @var array<string, mixed> $row */
            $row = (array) $provider;
            $providerId = (string) $row['id'];

            foreach ($this->hoursFor($row['reminder_hours'] ?? null) as $hours) {
                $windowEnd = $now->addHours($hours);

                $appointments = DB::table('appointments as a')
                    ->leftJoin('branches as b', 'b.id', '=', 'a.branch_id')
                    ->leftJoin('doctor_profiles as d', 'd.id', '=', 'a.doctor_profile_id')
                    ->leftJoin('users as u', 'u.id', '=', 'd.user_id')
                    ->leftJoin('patients as p', 'p.id', '=', 'a.patient_id')
                    ->where('a.provider_id', $providerId)
                    ->whereIn('a.status', ['confirmed', 'awaiting_payment', 'pending_approval'])
                    ->where('a.starts_at', '>', $now->toDateTimeString())
                    ->where('a.starts_at', '<=', $windowEnd->toDateTimeString())
                    // Each interval is claimed on its own: the day-before reminder
                    // being sent says nothing about the two-hour one.
                    ->whereNotExists(function ($query) use ($providerId, $hours): void {
                        $query->select(DB::raw('1'))
                            ->from('appointment_reminders as r')
                            ->whereColumn('r.appointment_id', 'a.id')
                            ->where('r.provider_id', $providerId)
                            ->where('r.hours_before', $hours);
                    })
                    ->orderBy('a.starts_at')
                    ->get([
                        'a.id',
                        'a.booking_reference',
                        'a.starts_at',
                        'a.branch_id',
                        'a.patient_id',
                        'b.name as branch_name',
                        'b.timezone as branch_timezone',
                        'u.name as doctor_name',
                        'p.user_id as patient_user_id',
                    ])
                    ->all();

                foreach ($appointments as $appointment) {
                    /** @var array<string, mixed> $visit */
                    $visit = (array) $appointment;
                    $appointmentId = (string) $visit['id'];
                    $userId = $visit['patient_user_id'] === null ? null : (string) $visit['patient_user_id'];

                    if ($userId === null || $userId === '') {
                        continue;
                    }

                    // Claim the interval first: the unique key is the promise that a
                    // second run finds the row and stops.
                    $claimed = DB::table('appointment_reminders')->insertOrIgnore([
                        'id' => (string) Str::uuid(),
                        'provider_id' => $providerId,
                        'appointment_id' => $appointmentId,
                        'hours_before' => $hours,
                        'sent_at' => $now->toDateTimeString(),
                        'created_at' => $now->toDateTimeString(),
                    ]);

                    if ($claimed === 0) {
                        continue;
                    }

                    $timezone = is_string($visit['branch_timezone'] ?? null) ? (string) $visit['branch_timezone'] : 'Africa/Cairo';
                    $startsAt = CarbonImmutable::parse((string) $visit['starts_at'], 'UTC')->setTimezone($timezone);

                    Outbox::record(
                        'appointment.reminder',
                        'appointment',
                        $appointmentId,
                        [
                            'hours_before' => $hours,
                            'booking_reference' => (string) $visit['booking_reference'],
                            'branch_name' => $visit['branch_name'] === null ? '' : (string) $visit['branch_name'],
                            'doctor_name' => $visit['doctor_name'] === null ? '' : (string) $visit['doctor_name'],
                            'starts_at' => $startsAt->toIso8601String(),
                        ],
                        [$userId],
                        $providerId,
                    );

                    $sent[] = ['appointment' => $appointmentId, 'hours' => $hours];
                }
            }
        }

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
