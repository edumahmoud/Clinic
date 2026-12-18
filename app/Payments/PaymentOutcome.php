<?php

declare(strict_types=1);

namespace App\Payments;

/**
 * The result of a money operation.
 *
 * `state` is the obligation's state after the call, or `conflict` with a reason
 * when nothing was recorded. Money operations are never retried blindly: a repeated
 * request returns the first outcome as a replay.
 */
final readonly class PaymentOutcome
{
    public function __construct(
        public string $state,
        public string $obligationId,
        public ?string $reason = null,
        public bool $replayed = false,
    ) {}

    public function isSuccess(): bool
    {
        return $this->reason === null;
    }

    public function httpStatus(): int
    {
        if (! $this->isSuccess()) {
            return 409;
        }

        return $this->replayed ? 200 : 201;
    }
}
