<?php

declare(strict_types=1);

namespace App\Notifications;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * «تذكير»: the desk reminds a patient of a visit he already has.
 *
 * One person asking another, so it carries the time, the branch and the doctor - the
 * three things a patient needs to act on it. It is not a campaign: nothing is composed,
 * no offer is attached, and the words come from the same notification the system sends.
 *
 * A double tap must not spam a patient, so one reminder per visit is allowed inside a
 * short window. The check and the write happen under a lock on the visit row, so two
 * taps arriving at once queue behind each other rather than both passing the check.
 */
final class DeskReminder
{
    /** How long a visit keeps its reminder: a second tap inside this window sends nothing. */
    public const WINDOW_MINUTES = 10;

    /**
     * Send one reminder, or say why nothing was sent.
     *
     * @return array{sent: bool, reason?: string, appointment_id: string}
     */
    public function send(string $providerId, string $appointmentId, ?string $actorUserId = null, ?CarbonImmutable $now = null): array
    {
        $now = ($now ?? CarbonImmutable::now('UTC'))->utc();

        return DB::transaction(function () use ($providerId, $appointmentId, $actorUserId, $now): array {
            // The lock is the visit, not the reminder: it serialises two taps on the same
            // row and leaves every other visit free to remind at the same moment.
            $visit = DB::table('appointments as a')
                ->join('patients as pt', 'pt.id', '=', 'a.patient_id')
                ->leftJoin('doctor_profiles as dp', 'dp.id', '=', 'a.doctor_profile_id')
                ->leftJoin('users as du', 'du.id', '=', 'dp.user_id')
                ->leftJoin('branches as b', 'b.id', '=', 'a.branch_id')
                ->where('a.provider_id', $providerId)
                ->where('a.id', $appointmentId)
                ->lockForUpdate()
                ->first([
                    'a.id',
                    'a.status',
                    'a.starts_at',
                    'a.ends_at',
                    'a.branch_id',
                    'a.doctor_profile_id',
                    'a.booking_reference',
                    'pt.user_id as patient_user_id',
                    'pt.display_name as patient_name',
                    'du.name as doctor_name',
                    'b.name as branch_name',
                    'b.timezone as branch_timezone',
                ]);

            if ($visit === null) {
                return ['sent' => false, 'reason' => 'appointment_not_found', 'appointment_id' => $appointmentId];
            }

            /** @var array<string, mixed> $row */
            $row = (array) $visit;

            $patientUserId = $row['patient_user_id'] ?? null;

            if (! is_string($patientUserId) || $patientUserId === '') {
                return ['sent' => false, 'reason' => 'patient_has_no_account', 'appointment_id' => $appointmentId];
            }

            // Only a visit still ahead of the patient is worth reminding him about: a
            // finished one, a cancelled one and a no-show are history.
            $status = (string) $row['status'];
            if (! in_array($status, ['confirmed', 'pending_approval', 'awaiting_payment'], true)) {
                return ['sent' => false, 'reason' => 'visit_not_remindable', 'appointment_id' => $appointmentId];
            }

            $recent = DB::table('outbox_events')
                ->where('event_type', Outbox::DESK_REMINDER)
                ->where('aggregate_type', 'appointment')
                ->where('aggregate_id', $appointmentId)
                ->where('occurred_at', '>=', $now->subMinutes(self::WINDOW_MINUTES)->toDateTimeString())
                ->exists();

            if ($recent) {
                return ['sent' => false, 'reason' => 'reminder_recent', 'appointment_id' => $appointmentId];
            }

            $timezone = is_string($row['branch_timezone'] ?? null) && $row['branch_timezone'] !== ''
                ? (string) $row['branch_timezone']
                : 'Africa/Cairo';

            $startsAt = CarbonImmutable::parse((string) $row['starts_at'], 'UTC')->setTimezone($timezone);

            Outbox::record(
                Outbox::DESK_REMINDER,
                'appointment',
                $appointmentId,
                [
                    'appointment_id' => $appointmentId,
                    'booking_reference' => (string) ($row['booking_reference'] ?? ''),
                    'status' => $status,
                    'starts_at' => $startsAt->toIso8601String(),
                    'ends_at' => CarbonImmutable::parse((string) $row['ends_at'], 'UTC')->setTimezone($timezone)->toIso8601String(),
                    'time' => $startsAt->format('H:i'),
                    'branch_id' => (string) ($row['branch_id'] ?? ''),
                    'branch_name' => (string) ($row['branch_name'] ?? ''),
                    'doctor_profile_id' => (string) ($row['doctor_profile_id'] ?? ''),
                    'doctor_name' => (string) ($row['doctor_name'] ?? ''),
                    'patient_name' => (string) ($row['patient_name'] ?? ''),
                    'branch_timezone' => $timezone,
                    'reminded_by' => $actorUserId,
                ],
                [$patientUserId],
                $providerId,
            );

            return ['sent' => true, 'appointment_id' => $appointmentId];
        });
    }
}
