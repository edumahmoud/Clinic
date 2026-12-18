<?php

declare(strict_types=1);

namespace App\Booking;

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
        string $actorUserId,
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

                $timezone = BranchTime::timezone($providerId, (string) $row['branch_id']);
                $startsAt = CarbonImmutable::parse((string) $row['starts_at'], 'UTC');

                GuardLock::lock([[
                    'doctor' => (string) $row['doctor_profile_id'],
                    'date' => GuardLock::serviceDate($startsAt, $timezone),
                ]]);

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
