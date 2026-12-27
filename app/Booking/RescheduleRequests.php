<?php

declare(strict_types=1);

namespace App\Booking;

use App\Notifications\Outbox;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * A patient's move, as a request the centre decides.
 *
 * The app is where a patient asks for another time; the centre is where a person says
 * whether the doctor can take it. Until that person decides, the visit does not move -
 * its slot, its time and its status are exactly what they were - so the patient never
 * arrives at a clinic expecting a time nobody agreed to.
 *
 * Approving is the real move: it goes through the booking service's own reschedule, which
 * is what writes the history and sends the patient the new time. A rejection writes the
 * decision and tells the patient their original time stands.
 */
final class RescheduleRequests
{
    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    /** The visit states a patient may ask to move. */
    private const MOVABLE = ['pending_approval', 'awaiting_payment', 'confirmed'];

    public function __construct(private readonly BookingService $bookings) {}

    /**
     * The patient asks for another time.
     *
     * A second ask replaces the first rather than stacking: the centre's queue is a list
     * of patients waiting for an answer, and one patient asking twice is one row.
     *
     * @return array<string, mixed>
     */
    public function request(string $providerId, string $appointmentId, string $slotId, string $userId): array
    {
        return DB::transaction(function () use ($providerId, $appointmentId, $slotId, $userId): array {
            $visit = DB::table('appointments')
                ->where('provider_id', $providerId)
                ->where('id', $appointmentId)
                ->first(['id', 'patient_id', 'slot_id', 'starts_at', 'status']);

            abort_if($visit === null, 404, 'appointment_not_found');

            /** @var array<string, mixed> $row */
            $row = (array) $visit;

            abort_unless(in_array((string) $row['status'], self::MOVABLE, true), 409, 'appointment_cannot_move');

            $slot = DB::table('appointment_slots')
                ->where('provider_id', $providerId)
                ->where('id', $slotId)
                ->first(['id', 'starts_at', 'status']);

            abort_if($slot === null, 422, 'slot_not_found');

            /** @var array<string, mixed> $slotRow */
            $slotRow = (array) $slot;

            abort_unless((string) $slotRow['status'] === 'open', 409, 'slot_not_open');

            $now = now();

            $existing = DB::table('appointment_reschedule_requests')
                ->where('provider_id', $providerId)
                ->where('appointment_id', $appointmentId)
                ->where('state', self::PENDING)
                ->value('id');

            $attributes = [
                'patient_id' => (string) $row['patient_id'],
                'requested_by_user_id' => $userId,
                'current_slot_id' => $row['slot_id'] === null ? null : (string) $row['slot_id'],
                'requested_slot_id' => (string) $slotRow['id'],
                'current_starts_at' => (string) $row['starts_at'],
                'requested_starts_at' => (string) $slotRow['starts_at'],
                'updated_at' => $now,
            ];

            if (is_string($existing)) {
                DB::table('appointment_reschedule_requests')->where('id', $existing)->update($attributes);
                $id = $existing;
            } else {
                $id = (string) Str::uuid();

                DB::table('appointment_reschedule_requests')->insert($attributes + [
                    'id' => $id,
                    'provider_id' => $providerId,
                    'appointment_id' => $appointmentId,
                    'state' => self::PENDING,
                    'created_at' => $now,
                ]);
            }

            return $this->row($providerId, $id);
        });
    }

    /**
     * The queue the centre works through: every patient waiting for an answer, oldest
     * first, with the time they hold and the time they asked for.
     *
     * @return array<int, array<string, mixed>>
     */
    public function queue(string $providerId, ?string $branchId = null): array
    {
        $rows = DB::table('appointment_reschedule_requests as r')
            ->join('appointments as a', function ($join): void {
                $join->on('a.id', '=', 'r.appointment_id')->on('a.provider_id', '=', 'r.provider_id');
            })
            ->join('patients as p', 'p.id', '=', 'r.patient_id')
            ->join('users as u', 'u.id', '=', 'p.user_id')
            ->where('r.provider_id', $providerId)
            ->where('r.state', self::PENDING)
            ->when($branchId !== null, static fn ($query) => $query->where('a.branch_id', $branchId))
            ->orderBy('r.created_at')
            ->get([
                'r.id',
                'r.appointment_id',
                'r.current_starts_at',
                'r.requested_starts_at',
                'r.created_at',
                'a.branch_id',
                'a.booking_reference',
                'a.status as appointment_status',
                'u.name as patient_name',
                'u.phone as patient_phone',
            ]);

        return $rows->map(static fn (object $row): array => (array) $row)->all();
    }

    /**
     * The centre agrees: the visit moves to the time the patient asked for.
     *
     * The move is the booking service's own, so the history, the released slot and the
     * patient's push are the ones a move always produces - the patient hears the new
     * time from the same message as any other move.
     *
     * @return array<string, mixed>
     */
    public function approve(string $providerId, string $requestId, string $actorUserId, ?string $correlationId = null): array
    {
        return DB::transaction(function () use ($providerId, $requestId, $actorUserId, $correlationId): array {
            $request = $this->lock($providerId, $requestId);

            // Agreeing to the new time is not the confirmation call: the visit moves and
            // stays محجوز, because nobody has rung the patient about it.
            $this->bookings->reschedule(
                $providerId,
                (string) $request['appointment_id'],
                (string) $request['requested_slot_id'],
                $actorUserId,
                AppointmentHistory::PROVIDER,
                $correlationId,
                false,
            );

            DB::table('appointment_reschedule_requests')
                ->where('id', $requestId)
                ->update([
                    'state' => self::APPROVED,
                    'decided_by_user_id' => $actorUserId,
                    'decided_at' => now(),
                    'updated_at' => now(),
                ]);

            return $this->row($providerId, $requestId);
        });
    }

    /**
     * The centre says no: the visit stays where it is and the patient is told so.
     *
     * @return array<string, mixed>
     */
    public function reject(string $providerId, string $requestId, string $actorUserId, ?string $note = null): array
    {
        return DB::transaction(function () use ($providerId, $requestId, $actorUserId, $note): array {
            $request = $this->lock($providerId, $requestId);

            DB::table('appointment_reschedule_requests')
                ->where('id', $requestId)
                ->update([
                    'state' => self::REJECTED,
                    'decided_by_user_id' => $actorUserId,
                    'decided_at' => now(),
                    'decision_note' => $note === null ? null : mb_substr($note, 0, 255),
                    'updated_at' => now(),
                ]);

            $patientUserId = DB::table('patients')->where('id', (string) $request['patient_id'])->value('user_id');

            // The patient asked for this and the centre answered: the answer is the one
            // thing here that must reach them without them opening the app.
            Outbox::record(
                'appointment.reschedule_declined',
                'appointment',
                (string) $request['appointment_id'],
                [
                    'appointment_id' => (string) $request['appointment_id'],
                    'starts_at' => (string) $request['current_starts_at'],
                    'requested_starts_at' => (string) $request['requested_starts_at'],
                ],
                [is_string($patientUserId) ? $patientUserId : null],
                $providerId,
            );

            return $this->row($providerId, $requestId);
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function lock(string $providerId, string $requestId): array
    {
        $row = DB::table('appointment_reschedule_requests')
            ->where('provider_id', $providerId)
            ->where('id', $requestId)
            ->lockForUpdate()
            ->first();

        abort_if($row === null, 404, 'request_not_found');

        /** @var array<string, mixed> $request */
        $request = (array) $row;

        abort_unless((string) $request['state'] === self::PENDING, 409, 'request_already_decided');

        return $request;
    }

    /**
     * @return array<string, mixed>
     */
    private function row(string $providerId, string $requestId): array
    {
        $row = DB::table('appointment_reschedule_requests')
            ->where('provider_id', $providerId)
            ->where('id', $requestId)
            ->first();

        abort_if($row === null, 404, 'request_not_found');

        return (array) $row;
    }
}
