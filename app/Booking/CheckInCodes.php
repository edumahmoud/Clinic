<?php

declare(strict_types=1);

namespace App\Booking;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The pass that turns a confirmed appointment into a checked-in one.
 *
 * It is not a second way to change an appointment's state: redeeming a code calls the
 * same AppointmentLifecycle transition the front desk uses, so the state machine, the
 * history row and the notifications are the ones that already exist. What the code adds
 * is a credential that belongs to one visit, works once, and dies in minutes.
 *
 * Only the hash is stored. A code that leaks out of the database is a hash, and a hash
 * cannot be presented.
 */
final class CheckInCodes
{
    /** How long a pass lives. Long enough to walk from the car, short enough to matter. */
    public const TTL_MINUTES = 15;

    public function __construct(private readonly AppointmentLifecycle $lifecycle) {}

    /**
     * Issue a pass for one appointment, replacing any unused pass for it.
     *
     * @return array{code: string, expires_at: string}
     */
    public function issue(string $providerId, string $appointmentId, string $actorUserId): array
    {
        $appointment = DB::table('appointments')
            ->where('provider_id', $providerId)
            ->where('id', $appointmentId)
            ->first();

        if ($appointment === null) {
            throw new CheckInRefused('appointment_not_found', 404);
        }

        /** @var array<string, mixed> $row */
        $row = (array) $appointment;

        if ((string) $row['status'] !== 'confirmed') {
            throw new CheckInRefused('appointment_not_confirmed');
        }

        $code = bin2hex(random_bytes(24));
        $now = now();
        $expiresAt = $now->copy()->addMinutes(self::TTL_MINUTES);

        DB::transaction(function () use ($providerId, $appointmentId, $actorUserId, $code, $now, $expiresAt): void {
            // One live pass per appointment: issuing again closes the window the earlier
            // code had rather than leaving several ways in.
            DB::table('appointment_checkin_codes')
                ->where('provider_id', $providerId)
                ->where('appointment_id', $appointmentId)
                ->whereNull('used_at')
                ->where('expires_at', '>', $now)
                ->update(['expires_at' => $now]);

            DB::table('appointment_checkin_codes')->insert([
                'id' => (string) Str::uuid(),
                'provider_id' => $providerId,
                'appointment_id' => $appointmentId,
                'code_hash' => hash('sha256', $code),
                'issued_by_user_id' => $actorUserId,
                'expires_at' => $expiresAt,
                'created_at' => $now,
            ]);
        });

        return [
            'code' => $code,
            'expires_at' => $expiresAt->toDateTimeString(),
        ];
    }

    /**
     * Redeem a pass: the appointment checks itself in, once.
     *
     * @return array{appointment_id: string, provider_id: string, status: string}
     */
    public function redeem(string $code): array
    {
        $hash = hash('sha256', $code);

        $record = DB::table('appointment_checkin_codes')->where('code_hash', $hash)->first();

        if ($record === null) {
            throw new CheckInRefused('code_not_found', 404);
        }

        /** @var array<string, mixed> $row */
        $row = (array) $record;

        if ($row['used_at'] !== null) {
            throw new CheckInRefused('code_already_used');
        }

        if (now()->greaterThan($row['expires_at'])) {
            throw new CheckInRefused('code_expired');
        }

        $providerId = (string) $row['provider_id'];
        $appointmentId = (string) $row['appointment_id'];

        // The pass is the credential, so the transition is recorded against the patient
        // whose visit it is; an appointment with no patient account has nobody to be.
        $actorUserId = DB::table('appointments as appointments')
            ->join('patients as patients', 'patients.id', '=', 'appointments.patient_id')
            ->where('appointments.provider_id', $providerId)
            ->where('appointments.id', $appointmentId)
            ->value('patients.user_id');

        if (! is_string($actorUserId) || $actorUserId === '') {
            throw new CheckInRefused('patient_has_no_account');
        }

        // Claim the pass before the transition: the conditional update is what makes two
        // simultaneous scans resolve to one check-in, not two.
        $claimed = DB::table('appointment_checkin_codes')
            ->where('id', (string) $row['id'])
            ->whereNull('used_at')
            ->update(['used_at' => now()]);

        if ($claimed === 0) {
            throw new CheckInRefused('code_already_used');
        }

        $result = $this->lifecycle->transition(
            $providerId,
            $appointmentId,
            'check-in',
            $actorUserId,
            'patient',
            'self_check_in',
            (string) $row['id'],
        );

        if (! $result->isSuccess()) {
            // The pass was not spent: put it back so a refused check-in (a cancelled
            // appointment, say) does not burn the patient's only code.
            DB::table('appointment_checkin_codes')
                ->where('id', (string) $row['id'])
                ->update(['used_at' => null]);

            throw new CheckInRefused((string) $result->reason);
        }

        return [
            'appointment_id' => $appointmentId,
            'provider_id' => $providerId,
            'status' => (string) $result->status,
        ];
    }
}
