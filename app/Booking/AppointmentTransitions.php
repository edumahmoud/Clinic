<?php

declare(strict_types=1);

namespace App\Booking;

/**
 * The appointment state machine, as the transition table in
 * docs/booking/booking-state-machine-and-concurrency-v1.md defines it.
 *
 * An action is only legal from the state it names; everything else is refused
 * rather than guessed at. `start` is part of the table because `completed` is only
 * reachable from `in_progress`, so a check-in alone cannot finish a visit.
 */
final class AppointmentTransitions
{
    /** @var array<string, array<string, string>> action => [from => to] */
    public const MAP = [
        // 'approve' and 'reject' are retired with the approval product: they stay in
        // the table for rows written before the decision, and no route offers them.
        'approve' => ['pending_approval' => 'confirmed'],
        'reject' => ['pending_approval' => 'rejected'],
        // A verified online payment is what turns a paid-in-advance booking into a
        // confirmed one. It is not a staff action: no route offers it, and it is applied
        // by the payment path inside the same transaction as the ledger entry.
        'payment_confirmed' => ['awaiting_payment' => 'confirmed'],
        'check-in' => ['confirmed' => 'checked_in'],
        'start' => ['checked_in' => 'in_progress'],
        'complete' => ['in_progress' => 'completed'],
        // A visit the desk checked in, or one the doctor started and never finished, is
        // still a visit somebody has to answer for: the centre closes it by hand, and the
        // sweep closes it at the end of its day. `confirmed` was the only source while
        // the no-show was the desk's word on a patient who never arrived.
        'no-show' => [
            'confirmed' => 'no_show',
            'checked_in' => 'no_show',
            'in_progress' => 'no_show',
        ],
    ];

    public static function target(string $action, string $fromStatus): ?string
    {
        return self::MAP[$action][$fromStatus] ?? null;
    }

    public static function exists(string $action): bool
    {
        return array_key_exists($action, self::MAP);
    }

    /**
     * The states an action can be taken from.
     *
     * @return array<int, string>
     */
    public static function sources(string $action): array
    {
        return array_keys(self::MAP[$action] ?? []);
    }
}
