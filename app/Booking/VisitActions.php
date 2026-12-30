<?php

declare(strict_types=1);

namespace App\Booking;

use App\Authorization\ProviderAccess;
use App\Support\FeatureGate;
use Carbon\CarbonImmutable;

/**
 * What this caller may do to this visit, decided by the server.
 *
 * The client renders buttons from this answer and from nothing else: no role name
 * ever reaches the browser. Each entry is the conjunction of four facts - the
 * state machine's own table, the payment-first rule, the caller's capability on
 * the visit's own branch, and the launch gate that guards the transition routes -
 * so a button that is offered is a request that will not be refused.
 */
final class VisitActions
{
    /**
     * @param  array<string, mixed>  $row  the visit row: status, branch_id, starts_at
     * @param  array{obligation_id: string|null, amount_due_minor: int|null, collected: bool}  $money
     * @param  array{doctor_profile_id: string|null}  $actor  the caller's own doctor profile, if any
     * @return array<string, bool>
     */
    public static function forRow(
        array $row,
        ProviderAccess $access,
        string $providerId,
        array $money,
        array $actor,
        ?bool $canConfirm = null,
    ): array {
        $branchId = $row['branch_id'] === null ? null : (string) $row['branch_id'];
        $status = (string) $row['status'];

        // G-06 guards the transition routes: with the gate closed none of them
        // answers, so none of them may be offered.
        $gate = FeatureGate::enabled('G-06');

        // The desk arrives a patient and records a no-show. Nothing else: starting and
        // completing a visit are the visit's own doctor's decisions, and the money is
        // finance's, so a capability the caller does not hold never becomes a button.
        $desk = $gate
            && $access->mayActOnBranch($providerId, 'operations', $branchId);

        // The visit's own doctor, and the centre's owner beside him: the owner runs the
        // centre, so the two buttons are his too, and the history records him as the one
        // who pressed them.
        $ownDoctor = $gate
            && (
                ($actor['doctor_profile_id'] !== null
                    && $actor['doctor_profile_id'] === (string) $row['doctor_profile_id'])
                || $access->hasRole($providerId, 'provider_supervisor')
            );

        $finance = $access->mayActOnBranch($providerId, 'finance', $branchId);
        // Taking a payment is `collection`'s, with `finance` accepted beside it - the same
        // two names the API's own pay route answers to. A refund and the price itself stay
        // `finance`'s, and nothing here widens them.
        $collection = $access->mayActOnBranch($providerId, 'collection', $branchId);

        // The confirmation call is the `booking` grant's: the desk's operations does not
        // make the call. A provider-wide supervisor is the exception - the role is
        // provider-wide, and the owner of the centre must not be locked out of its own
        // operations by a capability he cannot grant himself. A list asks this once per
        // branch and hands the answer down: a capability lookup per row is a query per row.
        $booking = $canConfirm ?? $access->mayActOnBranch($providerId, 'booking', $branchId);

        // Ending a visit the call centre has already confirmed is the manager's own
        // decision: the desk's phone line decided what the call said, and the manager is
        // who answers for the centre afterwards. The role, not a capability: this is the
        // one action a capability cannot hand to somebody else.
        $manager = $gate && $access->hasRole($providerId, 'provider_supervisor');
        $phoneBooked = ! BookingChannels::takenAtDesk(isset($row['booking_channel']) ? (string) $row['booking_channel'] : null);
        $confirmation = (string) ($row['confirmation_state'] ?? 'booked');
        $live = in_array($status, ['confirmed', 'checked_in', 'in_progress'], true);
        $cancellable = in_array($status, ['pending_approval', 'awaiting_payment', 'confirmed', 'checked_in'], true);

        return [
            'check_in' => $desk && AppointmentTransitions::target('check-in', $status) !== null,
            // Collection first: a visit starts only once the ledger says it is paid.
            'start' => $ownDoctor
                && $money['collected']
                && AppointmentTransitions::target('start', $status) !== null,
            'complete' => $ownDoctor && AppointmentTransitions::target('complete', $status) !== null,
            'no_show' => $desk
                && AppointmentTransitions::target('no-show', $status) !== null
                && self::pastGrace($row),
            'collect' => ($finance || $collection) && ($money['amount_due_minor'] ?? 0) > 0,
            'receipt' => $finance,
            // The three buttons of the confirmation call. Cancelling is the booking
            // route's own cancel, offered here so the screen has all three together.
            // A booking the desk took in person was not a phone call, so the two phone
            // outcomes are not offered for it: the button would be a refusal.
            'confirm_booking' => $booking && $phoneBooked && $live && $confirmation !== 'confirmed',
            'not_confirmed' => $booking && $phoneBooked && $live && $confirmation !== 'not_confirmed',
            'cancel_booking' => $booking && $live && $confirmation !== 'cancelled',
            // Any live visit, confirmed or still waiting for its call. The status set is
            // the one the cancellation itself accepts: in progress, finished and absent
            // are not bookings to cancel.
            'cancel_booking_manager' => $manager && $cancellable && $confirmation !== 'cancelled',
            // The honest confirmation: the desk says the person is here, and the record
            // says exactly that instead of a call nobody made. The desk's own grants
            // answer for it (`booking` or `operations`), never `calls`. A visit already
            // marked in person has nothing to record, and a phone-confirmed one only
            // offers the correction when no call could have happened - a desk booking.
            'confirm_in_person' => $gate
                && ($booking || $desk)
                && $live
                && $confirmation !== 'confirmed_in_person'
                && ($confirmation !== 'confirmed' || ! $phoneBooked),
        ];
    }

    /**
     * The same grace the lifecycle applies before a visit can be called a no-show.
     *
     * @param  array<string, mixed>  $row
     */
    private static function pastGrace(array $row): bool
    {
        if (! isset($row['starts_at'])) {
            return false;
        }

        $grace = (int) config('scheduling.no_show_grace_minutes', 0);

        return now()->gte(CarbonImmutable::parse((string) $row['starts_at'], 'UTC')->addMinutes($grace));
    }
}
