<?php

declare(strict_types=1);

namespace App\Scheduling;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * One slot, changed by hand: closed for a while, reopened, or moved.
 *
 * A slot that carries an appointment is never edited underneath the patient: the change
 * is refused and the appointment must be rescheduled instead. A moved slot may not
 * overlap another slot of the same offering and version, and may not land inside a
 * leave, because those are the two ways the booking path would otherwise promise a time
 * the doctor is not working.
 */
final class SlotOverrides
{
    /**
     * @return array<string, mixed>
     */
    public function update(
        string $providerId,
        string $slotId,
        ?string $status,
        ?CarbonImmutable $startsAt,
        ?CarbonImmutable $endsAt
    ): array {
        return DB::transaction(function () use ($providerId, $slotId, $status, $startsAt, $endsAt): array {
            $slot = DB::table('appointment_slots')
                ->where('provider_id', $providerId)
                ->where('id', $slotId)
                ->lockForUpdate()
                ->first();

            if ($slot === null) {
                throw new ScheduleRefused('slot_not_found', 404);
            }

            /** @var array<string, mixed> $row */
            $row = (array) $slot;

            if (($status !== null || $startsAt !== null || $endsAt !== null) && $this->inUse($providerId, $slotId)) {
                throw new ScheduleRefused('slot_has_an_appointment', 409);
            }

            $newStart = $startsAt?->utc()->toDateTimeString() ?? (string) $row['starts_at'];
            $newEnd = $endsAt?->utc()->toDateTimeString() ?? (string) $row['ends_at'];

            if ($newEnd <= $newStart) {
                throw new ScheduleRefused('slot_window_invalid', 422);
            }

            if ($startsAt !== null || $endsAt !== null) {
                $this->assertNoOverlap($providerId, $row, $newStart, $newEnd);
            }

            $newStatus = $status ?? (string) $row['status'];

            if (! in_array($newStatus, ['open', 'blocked'], true)) {
                throw new ScheduleRefused('slot_status_not_editable', 422);
            }

            // A slot reopened inside a leave is a slot the doctor is not working, so the
            // leave check runs whenever the result is open, not only when the window moved.
            if ($newStatus === 'open') {
                $this->assertNoLeave($providerId, $row, $newStart, $newEnd);
            }

            DB::table('appointment_slots')
                ->where('provider_id', $providerId)
                ->where('id', $slotId)
                ->update([
                    'starts_at' => $newStart,
                    'ends_at' => $newEnd,
                    'status' => $newStatus,
                    'updated_at' => now(),
                ]);

            $updated = DB::table('appointment_slots')
                ->where('provider_id', $providerId)
                ->where('id', $slotId)
                ->first();

            /** @var array<string, mixed> $data */
            $data = (array) $updated;

            return [
                'id' => (string) $data['id'],
                'offering_id' => (string) $data['offering_id'],
                'branch_id' => (string) $data['branch_id'],
                'starts_at' => (string) $data['starts_at'],
                'ends_at' => (string) $data['ends_at'],
                'status' => (string) $data['status'],
            ];
        });
    }

    private function inUse(string $providerId, string $slotId): bool
    {
        return DB::table('appointments')
            ->where('provider_id', $providerId)
            ->where('slot_id', $slotId)
            ->whereIn('status', ['confirmed', 'checked_in', 'in_progress'])
            ->exists();
    }

    /**
     * @param  array<string, mixed>  $slot
     */
    private function assertNoOverlap(string $providerId, array $slot, string $start, string $end): void
    {
        $overlap = DB::table('appointment_slots')
            ->where('provider_id', $providerId)
            ->where('offering_id', (string) $slot['offering_id'])
            ->where('schedule_version', (int) $slot['schedule_version'])
            ->where('id', '!=', (string) $slot['id'])
            ->where('status', '!=', 'cancelled')
            ->where('starts_at', '<', $end)
            ->where('ends_at', '>', $start)
            ->exists();

        if ($overlap) {
            throw new ScheduleRefused('slot_overlaps_another_slot', 409);
        }
    }

    /**
     * @param  array<string, mixed>  $slot
     */
    private function assertNoLeave(string $providerId, array $slot, string $start, string $end): void
    {
        $insideLeave = DB::table('schedule_exceptions as ex')
            ->join('doctor_schedules as sch', function ($join): void {
                $join->on('sch.id', '=', 'ex.schedule_id')
                    ->on('sch.provider_id', '=', 'ex.provider_id');
            })
            ->where('ex.provider_id', $providerId)
            // The week the slot came from is the doctor's in this branch, whichever service
            // the slot is sold as: matching on the offering alone would miss a week he
            // published before he had a service here.
            ->where('sch.branch_id', (string) $slot['branch_id'])
            ->where('sch.schedule_version', (int) $slot['schedule_version'])
            ->where(function ($doctor) use ($slot): void {
                $doctor->where('sch.doctor_profile_id', (string) $slot['doctor_profile_id'])
                    ->orWhere(function ($legacy) use ($slot): void {
                        $legacy->whereNull('sch.doctor_profile_id')
                            ->where('sch.offering_id', (string) $slot['offering_id']);
                    });
            })
            ->where('ex.approval_state', 'approved')
            ->whereIn('ex.exception_type', ['leave', 'closure', 'holiday'])
            ->where('ex.starts_at', '<', $end)
            ->where('ex.ends_at', '>', $start)
            ->exists();

        if ($insideLeave) {
            throw new ScheduleRefused('slot_inside_a_leave', 409);
        }
    }
}
