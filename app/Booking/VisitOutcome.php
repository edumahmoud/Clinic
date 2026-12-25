<?php

declare(strict_types=1);

namespace App\Booking;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Whether a visit is waiting for somebody to say what happened to it.
 *
 * A visit whose scheduled end has passed with nothing recorded - no attendance, no
 * no-show, no postponement - is not an upcoming visit any more, and it is not history
 * either. It is a visit the desk still owes an answer for. That is worked out from the
 * stored times on every read, so a grid drawn at five o'clock shows the nine o'clock visit
 * as needing an outcome even if the closer has not run yet, and a sweep that runs late
 * never changes what a screen says in the meantime.
 */
final class VisitOutcome
{
    /** The statuses that are still waiting for somebody to record an outcome. */
    public const AWAITING = ['pending_approval', 'awaiting_payment', 'confirmed', 'checked_in', 'in_progress'];

    /**
     * A visit past its own end with no outcome recorded.
     *
     * `$endsAt` is the appointment's stored end, in UTC as the database keeps it.
     */
    public static function isMissing(mixed $status, mixed $endsAt, ?DateTimeImmutable $now = null): bool
    {
        if (! in_array((string) $status, self::AWAITING, true)) {
            return false;
        }

        if (! is_string($endsAt) || $endsAt === '') {
            return false;
        }

        $utc = new DateTimeZone('UTC');
        $end = new DateTimeImmutable($endsAt, $utc);
        $at = $now ?? new DateTimeImmutable('now', $utc);

        return $end <= $at;
    }

    /**
     * The state a row reads as, which is the status unless the visit is owed an answer.
     */
    public static function stateOf(mixed $status, mixed $endsAt, ?DateTimeImmutable $now = null): string
    {
        return self::isMissing($status, $endsAt, $now) ? 'needs_outcome' : (string) $status;
    }
}
