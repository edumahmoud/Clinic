<?php

declare(strict_types=1);

namespace App\Booking;

use RuntimeException;

/**
 * A check-in step that cannot go ahead, with the reason and the status to answer with.
 */
final class CheckInRefused extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly int $status = 409)
    {
        parent::__construct($reason);
    }
}
