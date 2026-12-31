<?php

declare(strict_types=1);

namespace App\Booking;

use App\Notifications\Outbox;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The append-only record of appointment transitions.
 *
 * Every accepted transition writes exactly one row, in the same transaction that
 * moves the appointment, so the history can never disagree with the status.
 */
final class AppointmentHistory
{
    public const PATIENT = 'patient';

    public const PROVIDER = 'provider';

    public const PLATFORM = 'platform';

    public const SYSTEM = 'system';

    public static function record(
        string $providerId,
        string $appointmentId,
        ?string $fromStatus,
        string $toStatus,
        ?string $actorUserId,
        string $actorRole,
        ?string $reason = null,
        ?string $correlationId = null,
        // A move carries the time the visit came from, so the notice can say what it
        // moved from instead of only where it landed.
        ?string $previousStartsAt = null,
        // What the event says the visit became, when that is not what the row says. A
        // move keeps its state and so writes the same state twice; the event that tells
        // people about it is still the move, and this is how it stays one.
        ?string $eventToStatus = null,
    ): void {
        $now = now();

        DB::table('appointment_status_history')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $providerId,
            'appointment_id' => $appointmentId,
            'from_status' => $fromStatus,
            'to_status' => $toStatus,
            'reason' => $reason,
            'actor_user_id' => $actorUserId,
            'actor_role' => $actorRole,
            'occurred_at' => $now,
            'correlation_id' => $correlationId,
            'created_at' => $now,
        ]);

        // The event that tells people about the transition is written here, in the
        // same transaction: an appointment that did not move produces no event.
        Outbox::recordTransition($providerId, $appointmentId, $fromStatus, $eventToStatus ?? $toStatus, $actorRole, $previousStartsAt, $actorUserId);
    }
}
