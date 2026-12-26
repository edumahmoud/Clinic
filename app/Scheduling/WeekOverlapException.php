<?php

declare(strict_types=1);

namespace App\Scheduling;

use InvalidArgumentException;

/**
 * A week the clinic may not save: it puts the doctor in two places at once.
 *
 * The reason travels with the branch and the two windows, because the person who wrote the
 * week needs to see which branch and which hour clash, not only that something did.
 */
final class WeekOverlapException extends InvalidArgumentException
{
    public function __construct(
        public readonly string $reason,
        public readonly string $branchId,
        public readonly string $branchName,
        public readonly int $weekday,
        public readonly string $startsAt,
        public readonly string $endsAt,
        public readonly string $otherStartsAt,
        public readonly string $otherEndsAt,
    ) {
        parent::__construct($reason);
    }

    /**
     * The fields a client shows: the branch and the hour it already holds.
     *
     * @return array<string, mixed>
     */
    public function context(): array
    {
        return [
            'reason' => $this->reason,
            'branch_id' => $this->branchId,
            'branch_name' => $this->branchName,
            'weekday' => $this->weekday,
            'starts_at' => $this->startsAt,
            'ends_at' => $this->endsAt,
            'other_starts_at' => $this->otherStartsAt,
            'other_ends_at' => $this->otherEndsAt,
        ];
    }
}
