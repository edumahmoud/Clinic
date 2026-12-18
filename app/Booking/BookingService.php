<?php

declare(strict_types=1);

namespace App\Booking;

use Carbon\CarbonImmutable;
use Illuminate\Database\DeadlockException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Atomic booking.
 *
 * Order of operations inside one transaction (docs/database/physical-database-design-v2.md §4.3):
 *
 * 1. Resolve the idempotency key. The same key with the same payload replays the
 *    first result; the same key with a different payload is refused.
 * 2. Lock the doctor's guard row for the service date with SELECT ... FOR UPDATE.
 *    Every writer for that doctor and date queues here, so overlap checks cannot
 *    race.
 * 3. Re-read the slot under the lock and confirm it is still open with no live
 *    reservation.
 * 4. Write the appointment, its reservation, the doctor occupancy block, flip the
 *    slot and store the idempotency record.
 *
 * A lock wait timeout or deadlock is returned as a `conflict` result, not thrown:
 * the loser of a race deserves a 409 with a reason, not a 500. DB::transaction
 * reports those two as an Illuminate\Database\DeadlockException, which keeps the
 * driver message but drops the MySQL error number, so the number is read back
 * from that message.
 */
final class BookingService
{
    private const OPERATION = 'appointment.book';

    public function book(
        string $providerId,
        string $slotId,
        string $patientId,
        string $actorUserId,
        string $idempotencyKey,
        string $channel = 'web'
    ): BookingResult {
        $fingerprint = hash('sha256', $providerId.'|'.$slotId.'|'.$patientId);
        $keyHash = hash('sha256', $idempotencyKey);

        $existing = $this->findIdempotentResult($actorUserId, $keyHash, $fingerprint);

        if ($existing !== null) {
            return $existing;
        }

        try {
            return DB::transaction(function () use ($providerId, $slotId, $patientId, $actorUserId, $keyHash, $fingerprint, $channel): BookingResult {
                $slot = DB::table('appointment_slots')
                    ->where('provider_id', $providerId)
                    ->where('id', $slotId)
                    ->first();

                if ($slot === null) {
                    return new BookingResult('slot_unavailable', null, 'slot_not_found');
                }

                /** @var array<string, mixed> $slotRow */
                $slotRow = (array) $slot;

                $branchId = (string) $slotRow['branch_id'];
                $offeringId = (string) $slotRow['offering_id'];
                $startsAt = CarbonImmutable::parse((string) $slotRow['starts_at'], 'UTC');
                $endsAt = CarbonImmutable::parse((string) $slotRow['ends_at'], 'UTC');

                $offering = DB::table('doctor_service_branches')
                    ->where('provider_id', $providerId)
                    ->where('id', $offeringId)
                    ->first();

                if ($offering === null) {
                    return new BookingResult('slot_unavailable', null, 'offering_not_found');
                }

                /** @var array<string, mixed> $offeringRow */
                $offeringRow = (array) $offering;
                $doctorId = (string) $offeringRow['doctor_profile_id'];

                $branch = DB::table('branches')
                    ->where('provider_id', $providerId)
                    ->where('id', $branchId)
                    ->first();

                /** @var array<string, mixed> $branchRow */
                $branchRow = (array) $branch;
                $timezone = (string) ($branchRow['timezone'] ?? 'Africa/Cairo');
                $serviceDate = $startsAt->setTimezone($timezone)->toDateString();

                // 2. Serialize every writer for this doctor and date.
                DB::table('doctor_schedule_guards')->insertOrIgnore([
                    'doctor_profile_id' => $doctorId,
                    'service_date' => $serviceDate,
                    'created_at' => now(),
                ]);

                DB::table('doctor_schedule_guards')
                    ->where('doctor_profile_id', $doctorId)
                    ->where('service_date', $serviceDate)
                    ->lockForUpdate()
                    ->first();

                // 3. Re-read the slot under the lock.
                $lockedSlot = DB::table('appointment_slots')
                    ->where('provider_id', $providerId)
                    ->where('id', $slotId)
                    ->lockForUpdate()
                    ->first();

                /** @var array<string, mixed> $lockedRow */
                $lockedRow = (array) $lockedSlot;

                if (($lockedRow['status'] ?? null) !== 'open') {
                    return new BookingResult('slot_unavailable', null, 'slot_not_open');
                }

                $liveReservation = DB::table('appointment_reservations')
                    ->where('provider_id', $providerId)
                    ->where('slot_id', $slotId)
                    ->whereIn('state', ['active_hold', 'active_approval_request', 'confirmed'])
                    ->exists();

                if ($liveReservation) {
                    return new BookingResult('slot_unavailable', null, 'slot_already_reserved');
                }

                $overlap = DB::table('doctor_occupancy_blocks')
                    ->where('doctor_profile_id', $doctorId)
                    ->where('status', 'active')
                    ->where('occupied_start', '<', $endsAt->toDateTimeString())
                    ->where('occupied_end', '>', $startsAt->toDateTimeString())
                    ->exists();

                if ($overlap) {
                    return new BookingResult('slot_unavailable', null, 'doctor_busy');
                }

                $bookingMode = (string) $offeringRow['booking_mode'];
                $collectionPolicy = (string) $offeringRow['collection_policy'];

                [$status, $reservationState, $expiresAt] = $this->initialState($bookingMode, $collectionPolicy);

                $appointmentId = (string) Str::uuid();
                $now = now();

                DB::table('appointments')->insert([
                    'id' => $appointmentId,
                    'provider_id' => $providerId,
                    'branch_id' => $branchId,
                    'patient_id' => $patientId,
                    'doctor_profile_id' => $doctorId,
                    'offering_id' => $offeringId,
                    'slot_id' => $slotId,
                    'booking_mode' => $bookingMode,
                    'booking_channel' => $channel,
                    'starts_at' => $startsAt->toDateTimeString(),
                    'ends_at' => $endsAt->toDateTimeString(),
                    'duration_minutes' => (int) $offeringRow['duration_minutes'],
                    'price_minor' => (int) $offeringRow['price_minor'],
                    'currency' => (string) $offeringRow['currency'],
                    'status' => $status,
                    'actor_user_id' => $actorUserId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                DB::table('appointment_reservations')->insert([
                    'id' => (string) Str::uuid(),
                    'provider_id' => $providerId,
                    'appointment_id' => $appointmentId,
                    'slot_id' => $slotId,
                    'patient_id' => $patientId,
                    'requester_user_id' => $actorUserId,
                    'state' => $reservationState,
                    'expires_at' => $expiresAt,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                DB::table('doctor_occupancy_blocks')->insert([
                    'id' => (string) Str::uuid(),
                    'doctor_profile_id' => $doctorId,
                    'provider_id' => $providerId,
                    'appointment_id' => $appointmentId,
                    'occupied_start' => $startsAt->toDateTimeString(),
                    'occupied_end' => $endsAt->toDateTimeString(),
                    'status' => 'active',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                DB::table('appointment_slots')
                    ->where('provider_id', $providerId)
                    ->where('id', $slotId)
                    ->update(['status' => 'held', 'updated_at' => $now]);

                DB::table('booking_idempotency_records')->insert([
                    'id' => (string) Str::uuid(),
                    'actor_user_id' => $actorUserId,
                    'operation' => self::OPERATION,
                    'key_hash' => $keyHash,
                    'request_fingerprint' => $fingerprint,
                    'result_reference' => $appointmentId,
                    'result_status' => $status,
                    'expires_at' => $now->copy()->addDays(90),
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                return new BookingResult($status, $appointmentId);
            });
        } catch (Throwable $exception) {
            $code = $this->driverErrorCode($exception);

            if ($code === 1062) {
                // The unique key on the idempotency record fired: another request
                // with the same key committed first, so replay its result.
                $replay = $this->findIdempotentResult($actorUserId, $keyHash, $fingerprint);

                if ($replay !== null) {
                    return $replay;
                }

                return new BookingResult('slot_unavailable', null, 'slot_already_reserved');
            }

            $reason = match ($code) {
                1205 => 'lock_wait_timeout',
                1213 => 'deadlock',
                default => null,
            };

            if ($reason !== null) {
                return new BookingResult('conflict', null, $reason);
            }

            throw $exception;
        }
    }

    /**
     * The MySQL error number behind a failed write, wrapped or not.
     */
    private function driverErrorCode(Throwable $exception): ?int
    {
        if ($exception instanceof QueryException) {
            $code = $exception->errorInfo[1] ?? null;

            return is_int($code) ? $code : null;
        }

        if ($exception instanceof DeadlockException
            && preg_match('/\b(1205|1213)\b/', $exception->getMessage(), $matches) === 1) {
            return (int) $matches[1];
        }

        return null;
    }

    private function findIdempotentResult(string $actorUserId, string $keyHash, string $fingerprint): ?BookingResult
    {
        $record = DB::table('booking_idempotency_records')
            ->where('actor_user_id', $actorUserId)
            ->where('operation', self::OPERATION)
            ->where('key_hash', $keyHash)
            ->first();

        if ($record === null) {
            return null;
        }

        /** @var array<string, mixed> $row */
        $row = (array) $record;

        if (! hash_equals((string) $row['request_fingerprint'], $fingerprint)) {
            return new BookingResult('conflict', null, 'idempotency_key_reused_with_different_payload');
        }

        return new BookingResult(
            (string) $row['result_status'],
            $row['result_reference'] === null ? null : (string) $row['result_reference'],
            null,
            true
        );
    }

    /**
     * @return array{0: string, 1: string, 2: string|null}
     */
    private function initialState(string $bookingMode, string $collectionPolicy): array
    {
        if ($bookingMode === 'approval') {
            return ['pending_approval', 'active_approval_request', now()->addMinutes(30)->toDateTimeString()];
        }

        if ($collectionPolicy === 'online_required') {
            return ['awaiting_payment', 'active_hold', now()->addMinutes(10)->toDateTimeString()];
        }

        return ['confirmed', 'confirmed', null];
    }
}
