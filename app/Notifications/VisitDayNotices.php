<?php

declare(strict_types=1);

namespace App\Notifications;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The morning of the visit: one notice, in the branch's own clock.
 *
 * A visit booked today does not get it. The confirmation is the message that matters
 * there, and a notice that arrives before the person has put the phone down reads as
 * noise. Nothing here knows which message it is sending - it commits an event and the
 * outbox decides who hears it and on which channel.
 */
final class VisitDayNotices
{
    /**
     * The hour the morning notice goes out, in the branch's clock.
     *
     * The centre does not store its opening hour, so this is the narrower reading of
     * "on the day": late enough to be a morning, early enough to still be useful.
     */
    public const NOTICE_HOUR = 8;

    /**
     * Queue the notice for every visit that is today, and return what was queued.
     *
     * @return array<int, string>
     */
    public function sendDue(?CarbonImmutable $now = null): array
    {
        $now = ($now ?? CarbonImmutable::now('UTC'))->utc();
        $sent = [];

        $providers = DB::table('providers')
            ->whereIn('status', ['active', 'pending'])
            ->get(['id'])
            ->all();

        foreach ($providers as $provider) {
            /** @var array<string, mixed> $row */
            $row = (array) $provider;
            $providerId = (string) $row['id'];

            // A day reaches across timezones, so the window is wider than a day and the
            // branch's own clock decides which visits are today.
            $appointments = DB::table('appointments as a')
                ->leftJoin('branches as b', 'b.id', '=', 'a.branch_id')
                ->leftJoin('doctor_profiles as d', 'd.id', '=', 'a.doctor_profile_id')
                ->leftJoin('users as u', 'u.id', '=', 'd.user_id')
                ->leftJoin('patients as p', 'p.id', '=', 'a.patient_id')
                ->where('a.provider_id', $providerId)
                ->whereIn('a.status', ['confirmed', 'awaiting_payment', 'pending_approval'])
                ->where('a.starts_at', '>', $now->toDateTimeString())
                ->where('a.starts_at', '<=', $now->addHours(36)->toDateTimeString())
                ->orderBy('a.starts_at')
                ->get([
                    'a.id',
                    'a.booking_reference',
                    'a.starts_at',
                    'a.ends_at',
                    'a.branch_id',
                    'a.doctor_profile_id',
                    'a.status',
                    'a.created_at',
                    'b.name as branch_name',
                    'b.timezone as branch_timezone',
                    'u.name as doctor_name',
                    'p.display_name as patient_name',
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

                $timezone = is_string($visit['branch_timezone'] ?? null) ? (string) $visit['branch_timezone'] : 'Africa/Cairo';
                $startsAt = CarbonImmutable::parse((string) $visit['starts_at'], 'UTC')->setTimezone($timezone);
                $today = $now->setTimezone($timezone);

                if ($startsAt->toDateString() !== $today->toDateString()) {
                    continue;
                }

                if ($today->hour < self::NOTICE_HOUR) {
                    continue;
                }

                // Booked today, for today: the confirmation already said it.
                $bookedOn = $visit['created_at'] === null
                    ? null
                    : CarbonImmutable::parse((string) $visit['created_at'], 'UTC')->setTimezone($timezone);

                if ($bookedOn !== null && $bookedOn->toDateString() === $startsAt->toDateString()) {
                    continue;
                }

                $claimed = DB::table('appointment_day_notices')->insertOrIgnore([
                    'id' => (string) Str::uuid(),
                    'provider_id' => $providerId,
                    'appointment_id' => $appointmentId,
                    'sent_at' => $now->toDateTimeString(),
                    'created_at' => $now->toDateTimeString(),
                ]);

                if ($claimed === 0) {
                    continue;
                }

                Outbox::record(
                    Outbox::ON_ITS_DAY,
                    'appointment',
                    $appointmentId,
                    [
                        'appointment_id' => $appointmentId,
                        'booking_reference' => (string) $visit['booking_reference'],
                        'status' => (string) $visit['status'],
                        'starts_at' => $startsAt->toIso8601String(),
                        'ends_at' => CarbonImmutable::parse((string) $visit['ends_at'], 'UTC')->setTimezone($timezone)->toIso8601String(),
                        'branch_id' => (string) $visit['branch_id'],
                        'doctor_profile_id' => (string) $visit['doctor_profile_id'],
                        'time' => $startsAt->format('H:i'),
                        'branch_name' => $visit['branch_name'] === null ? '' : (string) $visit['branch_name'],
                        'doctor_name' => $visit['doctor_name'] === null ? '' : (string) $visit['doctor_name'],
                        'patient_name' => $visit['patient_name'] === null ? '' : (string) $visit['patient_name'],
                        'branch_timezone' => $timezone,
                    ],
                    [$userId],
                    $providerId,
                );

                $sent[] = $appointmentId;
            }
        }

        return $sent;
    }
}
