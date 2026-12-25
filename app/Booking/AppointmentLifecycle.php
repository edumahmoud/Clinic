<?php

declare(strict_types=1);

namespace App\Booking;

use App\Payments\ObligationService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Throwable;

/**
 * The one path for every staff-driven appointment transition.
 *
 * The same guard row a booking takes is locked first, the appointment is re-read
 * under that lock, and the state machine decides whether the move is legal. A
 * refusal is a conflict with a reason, never an exception. Capacity is released or
 * closed in the same transaction that records the transition, and every accepted
 * transition appends one history row.
 */
final class AppointmentLifecycle
{
    public function transition(
        string $providerId,
        string $appointmentId,
        string $action,
        // Null when nobody acted: the platform closing a visit the desk never recorded.
        ?string $actorUserId,
        string $actorRole,
        ?string $reason = null,
        ?string $correlationId = null,
    ): BookingResult {
        if (! AppointmentTransitions::exists($action)) {
            throw new InvalidArgumentException('Unknown appointment transition: '.$action);
        }

        try {
            return DB::transaction(function () use (
                $providerId,
                $appointmentId,
                $action,
                $actorUserId,
                $actorRole,
                $reason,
                $correlationId
            ): BookingResult {
                $appointment = DB::table('appointments')
                    ->where('provider_id', $providerId)
                    ->where('id', $appointmentId)
                    ->first();

                if ($appointment === null) {
                    return new BookingResult('conflict', null, 'appointment_not_found');
                }

                /** @var array<string, mixed> $row */
                $row = (array) $appointment;

                GuardLock::lockInterval(
                    (string) $row['doctor_profile_id'],
                    CarbonImmutable::parse((string) $row['starts_at'], 'UTC'),
                    CarbonImmutable::parse((string) $row['ends_at'], 'UTC'),
                );

                $locked = DB::table('appointments')
                    ->where('provider_id', $providerId)
                    ->where('id', $appointmentId)
                    ->lockForUpdate()
                    ->first();

                if ($locked === null) {
                    return new BookingResult('conflict', null, 'appointment_not_found');
                }

                /** @var array<string, mixed> $current */
                $current = (array) $locked;
                $from = (string) $current['status'];
                $to = AppointmentTransitions::target($action, $from);

                if ($to === null) {
                    return new BookingResult('conflict', null, 'transition_not_allowed');
                }

                // G-06, decided by the owner on 19 December 2026: collection first.
                // A visit starts only after the desk has recorded the payment for it,
                // so the doctor never begins work the clinic has not been paid for.
                // The ledger decides, not a column someone can set: the obligation's
                // state is derived from the transactions that were actually recorded.
                if ($action === 'start' && ! $this->hasCollected($providerId, $appointmentId)) {
                    return new BookingResult('conflict', null, 'payment_not_collected');
                }

                $startsAt = CarbonImmutable::parse((string) $current['starts_at'], 'UTC');

                if ($action === 'no-show') {
                    $graceMinutes = (int) config('scheduling.no_show_grace_minutes', 0);

                    if (now()->lt($startsAt->addMinutes($graceMinutes))) {
                        return new BookingResult('conflict', null, 'no_show_too_early');
                    }
                }

                $now = now();
                $slotId = $current['slot_id'] === null ? null : (string) $current['slot_id'];

                match ($action) {
                    'approve' => $this->confirmReservation($providerId, $appointmentId, $now),
                    'reject' => CapacityRelease::forAppointment(
                        $providerId,
                        $appointmentId,
                        $slotId,
                        'released',
                        'released',
                        $now,
                    ),
                    'complete', 'no-show' => $this->closeReservation($providerId, $appointmentId, $now),
                    default => null,
                };

                DB::table('appointments')
                    ->where('provider_id', $providerId)
                    ->where('id', $appointmentId)
                    ->update(['status' => $to, 'updated_at' => $now]);

                AppointmentHistory::record(
                    $providerId,
                    $appointmentId,
                    $from,
                    $to,
                    $actorUserId,
                    $actorRole,
                    $reason,
                    $correlationId,
                );

                $reference = isset($current['booking_reference'])
                    ? (string) $current['booking_reference']
                    : null;

                return new BookingResult($to, $appointmentId, null, false, false, $reference);
            });
        } catch (Throwable $exception) {
            if (DatabaseErrors::isConcurrency($exception)) {
                return new BookingResult('conflict', null, 'lock_wait_timeout');
            }

            throw $exception;
        }
    }

    /**
     * Whether the money for this visit is in.
     *
     * The obligation's amount was snapshotted at booking and the transactions are the
     * only record of what was taken and given back, so the answer is the same one the
     * finance screen shows. A visit with nothing owed passes: a booking whose price is
     * zero, a row written before obligations existed, and a charge the clinic voided
     * all have no money left to collect, and refusing them would close a door with
     * nothing behind it.
     */
    private function hasCollected(string $providerId, string $appointmentId): bool
    {
        $obligation = DB::table('payment_obligations')
            ->where('provider_id', $providerId)
            ->where('appointment_id', $appointmentId)
            ->orderByDesc('created_at')
            ->first(['id', 'state', 'amount_minor']);

        if ($obligation === null) {
            return true;
        }

        if ((string) $obligation->state === 'void') {
            return true;
        }

        $taken = (int) DB::table('payment_transactions')
            ->where('obligation_id', (string) $obligation->id)
            ->where('type', ObligationService::PAYMENT)
            ->sum('amount_minor');

        $givenBack = (int) DB::table('payment_transactions')
            ->where('obligation_id', (string) $obligation->id)
            ->where('type', ObligationService::REFUND)
            ->sum('amount_minor');

        return $taken - $givenBack >= (int) $obligation->amount_minor;
    }

    /**
     * Approval commits the capacity that was waiting: the deadline goes away with
     * the wait, because a confirmed reservation has no expiry.
     */
    private function confirmReservation(string $providerId, string $appointmentId, mixed $now): void
    {
        DB::table('appointment_reservations')
            ->where('provider_id', $providerId)
            ->where('appointment_id', $appointmentId)
            ->whereIn('state', CapacityRelease::BLOCKING_STATES)
            ->update(['state' => 'confirmed', 'expires_at' => null, 'updated_at' => $now]);
    }

    /**
     * A finished visit consumes its capacity: the block stays as history, and the
     * slot is not reopened because its time has passed.
     */
    private function closeReservation(string $providerId, string $appointmentId, mixed $now): void
    {
        DB::table('appointment_reservations')
            ->where('provider_id', $providerId)
            ->where('appointment_id', $appointmentId)
            ->whereIn('state', CapacityRelease::BLOCKING_STATES)
            ->update(['state' => 'completed', 'updated_at' => $now]);

        DB::table('doctor_occupancy_blocks')
            ->where('provider_id', $providerId)
            ->where('appointment_id', $appointmentId)
            ->where('status', 'active')
            ->update(['status' => 'completed', 'updated_at' => $now]);
    }
}
