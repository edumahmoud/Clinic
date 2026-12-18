<?php

declare(strict_types=1);

namespace App\Booking;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Releasing holds whose deadline has passed.
 *
 * Each candidate is handled in its own transaction that first takes the doctor
 * guard row for the service date, then locks the reservation and re-reads it. That
 * is the same lock order a booking takes, so expiry and booking serialize on the
 * same slot instead of racing, and a second sweep (or a second worker) that picks
 * the same candidate finds the state already moved and skips it.
 */
final class HoldExpiry
{
    /** Reservation states that block capacity and carry a deadline. */
    public const EXPIRABLE_STATES = ['active_hold', 'active_approval_request'];

    /**
     * @return array{examined: int, released: int, skipped: int}
     */
    public function releaseExpired(int $limit = 200): array
    {
        $candidates = DB::table('appointment_reservations as r')
            ->join('appointments as a', function ($join): void {
                $join->on('a.id', '=', 'r.appointment_id')
                    ->on('a.provider_id', '=', 'r.provider_id');
            })
            ->whereIn('r.state', self::EXPIRABLE_STATES)
            ->whereNotNull('r.expires_at')
            ->where('r.expires_at', '<=', now())
            ->orderBy('r.expires_at')
            ->limit($limit)
            ->select([
                'r.id as reservation_id',
                'r.provider_id',
                'r.appointment_id',
                'r.slot_id',
                'a.doctor_profile_id',
                'a.branch_id',
                'a.starts_at',
                'a.ends_at',
            ])
            ->get();

        $examined = 0;
        $released = 0;
        $skipped = 0;

        foreach ($candidates as $candidate) {
            /** @var array<string, mixed> $row */
            $row = (array) $candidate;
            $examined++;

            if ($this->releaseOne($row)) {
                $released++;
            } else {
                $skipped++;
            }
        }

        return ['examined' => $examined, 'released' => $released, 'skipped' => $skipped];
    }

    /**
     * @param  array<string, mixed>  $candidate
     */
    private function releaseOne(array $candidate): bool
    {
        $providerId = (string) $candidate['provider_id'];
        $appointmentId = (string) $candidate['appointment_id'];
        $reservationId = (string) $candidate['reservation_id'];
        $slotId = $candidate['slot_id'] === null ? null : (string) $candidate['slot_id'];

        try {
            return DB::transaction(function () use (
                $candidate,
                $providerId,
                $appointmentId,
                $reservationId,
                $slotId
            ): bool {
                GuardLock::lockInterval(
                    (string) $candidate['doctor_profile_id'],
                    CarbonImmutable::parse((string) $candidate['starts_at'], 'UTC'),
                    CarbonImmutable::parse((string) $candidate['ends_at'], 'UTC'),
                );

                $reservation = DB::table('appointment_reservations')
                    ->where('provider_id', $providerId)
                    ->where('id', $reservationId)
                    ->lockForUpdate()
                    ->first();

                if ($reservation === null) {
                    return false;
                }

                /** @var array<string, mixed> $held */
                $held = (array) $reservation;

                // Re-read under the lock: another sweep may have released it, and a
                // payment may have confirmed it while this sweep was waiting.
                if (! in_array((string) $held['state'], self::EXPIRABLE_STATES, true)) {
                    return false;
                }

                if ($held['expires_at'] === null
                    || CarbonImmutable::parse((string) $held['expires_at'], 'UTC')->greaterThan(now())) {
                    return false;
                }

                $appointment = DB::table('appointments')
                    ->where('provider_id', $providerId)
                    ->where('id', $appointmentId)
                    ->lockForUpdate()
                    ->first();

                if ($appointment === null) {
                    return false;
                }

                /** @var array<string, mixed> $current */
                $current = (array) $appointment;
                $status = (string) $current['status'];

                if (! in_array($status, ['pending_approval', 'awaiting_payment'], true)) {
                    return false;
                }

                // Money beats the clock: a hold whose obligation is paid must not be
                // expired under the patient, whatever the sweep thinks.
                $settled = DB::table('payment_obligations')
                    ->where('provider_id', $providerId)
                    ->where('appointment_id', $appointmentId)
                    ->whereIn('state', ['paid', 'partially_paid'])
                    ->exists();

                if ($settled) {
                    return false;
                }

                $now = now();

                // The reservation records why the capacity came back (expired);
                // the occupancy block only records that it is no longer held.
                CapacityRelease::forAppointment(
                    $providerId,
                    $appointmentId,
                    $slotId,
                    'expired',
                    'released',
                    $now,
                );

                DB::table('appointments')
                    ->where('provider_id', $providerId)
                    ->where('id', $appointmentId)
                    ->update(['status' => 'expired', 'updated_at' => $now]);

                AppointmentHistory::record(
                    $providerId,
                    $appointmentId,
                    $status,
                    'expired',
                    null,
                    AppointmentHistory::SYSTEM,
                    'reservation_expired',
                    $reservationId,
                );

                return true;
            });
        } catch (Throwable $exception) {
            if (DatabaseErrors::isConcurrency($exception)) {
                // Another writer holds the guard row; the next sweep picks it up.
                return false;
            }

            throw $exception;
        }
    }
}
