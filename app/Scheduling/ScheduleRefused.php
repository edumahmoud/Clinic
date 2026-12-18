<?php

declare(strict_types=1);

namespace App\Scheduling;

use RuntimeException;

/** A scheduling request the rules refuse, with the reason and status it answers with. */
final class ScheduleRefused extends RuntimeException
{
    public function __construct(
        public readonly string $reason,
        public readonly int $status,
    ) {
        parent::__construct($reason);
    }
}
