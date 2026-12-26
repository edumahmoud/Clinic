<?php

declare(strict_types=1);

namespace App\Scheduling;

use App\Booking\GuardLock;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * A doctor's leave: a window in which the doctor does not work.
 *
 * A leave is a schedule exception of type `leave`, so it rides the mechanism the
 * generator already honours: generation skips the window, availability hides it, and
 * a booking inside it is refused. Two leaves on the same offering may not overlap, and
 * a leave that would cover an appointment already on the books is refused rather than
 * silently stranding the patient: a patient still holding the slot for payment counts,
 * because blocking the slot under them is how a paying patient ends up on a day the
 * doctor is not working.
 */
final class ScheduleLeaves
{
    /**
     * @return array<string, mixed>
     */
    public function create(
        string $providerId,
        string $offeringId,
        string $actorId,
        CarbonImmutable $startsAt,
        CarbonImmutable $endsAt,
        ?string $reason
    ): array {
        if ($endsAt <= $startsAt) {
            throw new ScheduleRefused('leave_window_invalid', 422);
        }

        $offering = DB::table('doctor_service_branches')
            ->where('provider_id', $providerId)
            ->where('id', $offeringId)
            ->first(['doctor_profile_id', 'branch_id']);

        if ($offering === null) {
            throw new ScheduleRefused('published_schedule_not_found', 404);
        }

        /** @var array<string, mixed> $offeringRow */
        $offeringRow = (array) $offering;

        // A leave is time off the doctor's week in this branch: the week is his there, not
        // the service's, so the leave reaches every service he takes on in the same hours.
        $row = DoctorWeekScope::published(
            $providerId,
            (string) ($offeringRow['doctor_profile_id'] ?? ''),
            $offeringId,
            (string) ($offeringRow['branch_id'] ?? ''),
        );

        if ($row === null) {
            throw new ScheduleRefused('published_schedule_not_found', 404);
        }

        $scheduleId = (string) $row['id'];

        return DB::transaction(function () use ($providerId, $scheduleId, $actorId, $startsAt, $endsAt, $reason): array {
            // A leave is a write that consumes doctor time, so it queues behind every
            // booking in its window instead of racing one: without this lock a booking
            // that commits between the strand check and the block below leaves a
            // confirmed patient inside the leave.
            $doctorId = (string) DB::table('doctor_service_branches')
                ->where('provider_id', $providerId)
                ->where('id', $this->offeringId($providerId, $scheduleId))
                ->value('doctor_profile_id');

            if ($doctorId !== '') {
                GuardLock::lockRange($doctorId, $startsAt, $endsAt);
            }

            $overlap = DB::table('schedule_exceptions')
                ->where('provider_id', $providerId)
                ->where('schedule_id', $scheduleId)
                ->whereIn('exception_type', ['leave', 'closure', 'holiday'])
                ->where('starts_at', '<', $endsAt->utc()->toDateTimeString())
                ->where('ends_at', '>', $startsAt->utc()->toDateTimeString())
                ->exists();

            if ($overlap) {
                throw new ScheduleRefused('leave_overlaps_existing', 409);
            }

            $booked = DB::table('appointments as a')
                ->join('doctor_service_branches as o', 'o.id', '=', 'a.offering_id')
                ->where('a.provider_id', $providerId)
                ->where('o.id', $this->offeringId($providerId, $scheduleId))
                ->whereIn('a.status', ['confirmed', 'checked_in', 'in_progress', 'awaiting_payment', 'pending_approval'])
                ->where('a.starts_at', '<', $endsAt->utc()->toDateTimeString())
                ->where('a.ends_at', '>', $startsAt->utc()->toDateTimeString())
                ->exists();

            if ($booked) {
                throw new ScheduleRefused('leave_would_strand_appointments', 409);
            }

            $id = (string) Str::uuid();

            DB::table('schedule_exceptions')->insert([
                'id' => $id,
                'provider_id' => $providerId,
                'schedule_id' => $scheduleId,
                'exception_type' => 'leave',
                'starts_at' => $startsAt->utc()->toDateTimeString(),
                'ends_at' => $endsAt->utc()->toDateTimeString(),
                'reason' => $reason,
                'actor_user_id' => $actorId,
                'approval_state' => 'approved',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            // The slots the leave covers stop being bookable in the same transaction:
            // the booking path already refuses a slot that is not open, so this is the
            // one place that has to be right.
            DB::table('appointment_slots')
                ->where('provider_id', $providerId)
                ->where('offering_id', $this->offeringId($providerId, $scheduleId))
                ->where('status', 'open')
                ->where('starts_at', '<', $endsAt->utc()->toDateTimeString())
                ->where('ends_at', '>', $startsAt->utc()->toDateTimeString())
                ->update(['status' => 'blocked', 'updated_at' => now()]);

            return $this->present($providerId, $id);
        });
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function list(string $providerId, string $offeringId): array
    {
        $offering = DB::table('doctor_service_branches')
            ->where('provider_id', $providerId)
            ->where('id', $offeringId)
            ->first(['doctor_profile_id', 'branch_id']);

        if ($offering === null) {
            return [];
        }

        /** @var array<string, mixed> $offeringRow */
        $offeringRow = (array) $offering;

        // Every week the doctor has had in this branch: a leave written against an older
        // version is still time he is away, and it still reads here.
        $scheduleIds = DoctorWeekScope::inBranch(
            $providerId,
            (string) ($offeringRow['doctor_profile_id'] ?? ''),
            $offeringId,
            (string) ($offeringRow['branch_id'] ?? ''),
        )
            ->pluck('id')
            ->map(static fn (mixed $id): string => (string) $id)
            ->all();

        if ($scheduleIds === []) {
            return [];
        }

        return DB::table('schedule_exceptions')
            ->where('provider_id', $providerId)
            ->whereIn('schedule_id', $scheduleIds)
            ->whereIn('exception_type', ['leave', 'closure', 'holiday'])
            ->orderBy('starts_at')
            ->get()
            ->map(fn (object $row): array => $this->presentRow((array) $row))
            ->all();
    }

    public function delete(string $providerId, string $leaveId): void
    {
        DB::transaction(function () use ($providerId, $leaveId): void {
            $leave = DB::table('schedule_exceptions')
                ->where('provider_id', $providerId)
                ->where('id', $leaveId)
                ->whereIn('exception_type', ['leave', 'closure', 'holiday'])
                ->first();

            if ($leave === null) {
                throw new ScheduleRefused('leave_not_found', 404);
            }

            /** @var array<string, mixed> $row */
            $row = (array) $leave;

            DB::table('schedule_exceptions')
                ->where('provider_id', $providerId)
                ->where('id', $leaveId)
                ->delete();

            // Deleting a leave means the doctor is working again: the slots it blocked go
            // back to open, except the ones another leave still covers.
            DB::table('appointment_slots')
                ->where('provider_id', $providerId)
                ->where('offering_id', $this->offeringId($providerId, (string) $row['schedule_id']))
                ->where('status', 'blocked')
                ->where('starts_at', '<', (string) $row['ends_at'])
                ->where('ends_at', '>', (string) $row['starts_at'])
                ->whereNotExists(function ($query) use ($providerId): void {
                    $query->select(DB::raw('1'))
                        ->from('schedule_exceptions as other')
                        ->where('other.provider_id', $providerId)
                        ->whereIn('other.exception_type', ['leave', 'closure', 'holiday'])
                        ->where('other.approval_state', 'approved')
                        ->whereColumn('other.starts_at', '<', 'appointment_slots.ends_at')
                        ->whereColumn('other.ends_at', '>', 'appointment_slots.starts_at');
                })
                ->update(['status' => 'open', 'updated_at' => now()]);
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function present(string $providerId, string $id): array
    {
        $row = DB::table('schedule_exceptions')
            ->where('provider_id', $providerId)
            ->where('id', $id)
            ->first();

        /** @var array<string, mixed> $data */
        $data = (array) $row;

        return $this->presentRow($data);
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function presentRow(array $row): array
    {
        return [
            'id' => (string) $row['id'],
            'exception_type' => (string) $row['exception_type'],
            'starts_at' => (string) $row['starts_at'],
            'ends_at' => (string) $row['ends_at'],
            'reason' => $row['reason'],
        ];
    }

    private function offeringId(string $providerId, string $scheduleId): string
    {
        return (string) DB::table('doctor_schedules')
            ->where('provider_id', $providerId)
            ->where('id', $scheduleId)
            ->value('offering_id');
    }
}
