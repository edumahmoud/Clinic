<?php

declare(strict_types=1);

namespace App\Scheduling;

use App\Audit\AuditLog;
use App\Booking\AppointmentHistory;
use App\Booking\BookingService;
use App\Payments\ObligationService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * A doctor cannot work a window: part of a day, or the whole of it.
 *
 * An apology is not a leave with a nicer name. A leave is written before the diary has
 * anyone in it, so it refuses when a patient is already booked. An apology is written
 * after, and it has to answer for the people already holding those slots: each visit is
 * cancelled on the clinic's account, whatever it still owes is voided so the patient is
 * not chased for a visit that will not happen, and the whole thing is written to the
 * audit trail with the window the doctor named.
 *
 * The order matters: the visits are answered for first, then the window closes. Writing
 * the leave first would leave the visits stranded behind a closed diary, which is the
 * one state nobody can clean up from the desk.
 */
final class DoctorApology
{
    /** Statuses that still hold a slot: a visit that was never cancelled. */
    private const LIVE = ['confirmed', 'checked_in', 'in_progress', 'awaiting_payment', 'pending_approval'];

    public function __construct(
        private readonly ScheduleLeaves $leaves,
        private readonly BookingService $bookings,
        private readonly ObligationService $obligations,
        private readonly AuditLog $audit,
    ) {}

    /**
     * @return array{
     *     leave: array<string, mixed>,
     *     cancelled: array<int, string>,
     *     voided: array<int, string>,
     *     needs_refund: array<int, string>
     * }
     */
    public function record(
        string $providerId,
        string $offeringId,
        string $actorUserId,
        string $actorRole,
        CarbonImmutable $from,
        CarbonImmutable $to,
        ?string $reason,
    ): array {
        if ($to <= $from) {
            throw new ScheduleRefused('apology_window_invalid', 422);
        }

        // The offering is this centre's, checked here rather than trusted from the
        // caller: an id from another clinic must not close another clinic's diary.
        $owned = DB::table('doctor_service_branches')
            ->where('provider_id', $providerId)
            ->where('id', $offeringId)
            ->exists();

        if (! $owned) {
            throw new ScheduleRefused('offering_not_found', 404);
        }

        $cancelled = [];
        $voided = [];
        $needsRefund = [];

        $appointments = DB::table('appointments')
            ->where('provider_id', $providerId)
            ->where('offering_id', $offeringId)
            ->whereIn('status', self::LIVE)
            ->where('starts_at', '<', $to->utc()->toDateTimeString())
            ->where('ends_at', '>', $from->utc()->toDateTimeString())
            ->orderBy('starts_at')
            ->pluck('id')
            ->all();

        foreach ($appointments as $appointmentId) {
            $id = (string) $appointmentId;

            $result = $this->bookings->cancel(
                $providerId,
                $id,
                $actorUserId,
                AppointmentHistory::PROVIDER,
                $reason ?? 'doctor_apology',
            );

            if ($result->status !== 'cancelled_by_provider') {
                continue;
            }

            $cancelled[] = $id;

            $obligations = DB::table('payment_obligations')
                ->where('provider_id', $providerId)
                ->where('appointment_id', $id)
                ->get(['id', 'state'])
                ->all();

            foreach ($obligations as $obligation) {
                /** @var array<string, mixed> $row */
                $row = (array) $obligation;
                $state = (string) $row['state'];

                if ($state === 'void') {
                    continue;
                }

                // Money already taken belongs to the patient until it is given back, so
                // a paid visit is named for the refund desk instead of being voided
                // under them.
                if (in_array($state, ['paid', 'partially_paid'], true)) {
                    $needsRefund[] = (string) $row['id'];

                    continue;
                }

                $outcome = $this->obligations->void($providerId, (string) $row['id'], $actorUserId, $reason ?? 'doctor_apology');

                if ($outcome->state === 'void') {
                    $voided[] = (string) $row['id'];
                }
            }
        }

        // The window closes only after the people inside it have been answered for.
        $leave = $this->leaves->create(
            $providerId,
            $offeringId,
            $actorUserId,
            $from,
            $to,
            $reason ?? 'doctor_apology',
        );

        $this->audit->record(
            $providerId,
            $actorUserId,
            $actorRole,
            'schedule.apology',
            'schedule_exception',
            (string) ($leave['id'] ?? ''),
            [],
            [
                'from' => $from->utc()->toDateTimeString(),
                'to' => $to->utc()->toDateTimeString(),
                'cancelled' => $cancelled,
                'voided' => $voided,
                'needs_refund' => $needsRefund,
                'reason' => $reason,
            ],
        );

        return [
            'leave' => $leave,
            'cancelled' => $cancelled,
            'voided' => $voided,
            'needs_refund' => $needsRefund,
        ];
    }
}
