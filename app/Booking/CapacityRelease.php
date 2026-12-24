<?php

declare(strict_types=1);

namespace App\Booking;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Giving capacity back, in the transaction that records why.
 *
 * Cancellation, expiry and reschedule all release the same three things: the
 * reservation that blocks the slot, the doctor occupancy block, and the slot
 * itself. The slot only returns to `open` when no other blocking reservation
 * claims it, so a release can never oversell a slot that was already re-claimed.
 */
final class CapacityRelease
{
    /**
     * The states that hold a slot while nobody has confirmed them.
     *
     * A hold has a deadline and an approval request has one too; neither is a booking
     * yet. Named once here because the booking path, availability and the withdrawal a
     * schedule save runs all ask the same question, and three copies of a list is how
     * one of them ends up out of step with the others.
     */
    public const HOLDING_STATES = ['active_hold', 'active_approval_request'];

    /** Every state that blocks its slot: the two holds, and a confirmed booking. */
    public const BLOCKING_STATES = [...self::HOLDING_STATES, 'confirmed'];

    /**
     * @param  string  $reservationState  released or expired
     * @param  string  $occupancyState  released or expired
     */
    public static function forAppointment(
        string $providerId,
        string $appointmentId,
        ?string $slotId,
        string $reservationState,
        string $occupancyState,
        CarbonInterface $now,
    ): void {
        DB::table('appointment_reservations')
            ->where('provider_id', $providerId)
            ->where('appointment_id', $appointmentId)
            ->whereIn('state', self::BLOCKING_STATES)
            ->update(['state' => $reservationState, 'updated_at' => $now]);

        DB::table('doctor_occupancy_blocks')
            ->where('provider_id', $providerId)
            ->where('appointment_id', $appointmentId)
            ->where('status', 'active')
            ->update(['status' => $occupancyState, 'updated_at' => $now]);

        if ($slotId === null) {
            return;
        }

        $stillClaimed = DB::table('appointment_reservations')
            ->where('provider_id', $providerId)
            ->where('slot_id', $slotId)
            ->whereIn('state', self::BLOCKING_STATES)
            ->exists();

        if ($stillClaimed) {
            return;
        }

        DB::table('appointment_slots')
            ->where('provider_id', $providerId)
            ->where('id', $slotId)
            ->where('status', 'held')
            ->update(['status' => 'open', 'updated_at' => $now]);
    }
}
