<?php

declare(strict_types=1);

namespace App\Booking;

/**
 * The outcome of a booking attempt. The caller maps `status` to an HTTP code:
 * a created booking is 201, a replay of the same request is 200 with the original
 * result, and every refusal is a 409 with a machine-readable reason.
 */
final readonly class BookingResult
{
    public function __construct(
        public string $status,
        public ?string $appointmentId = null,
        public ?string $reason = null,
        public bool $replayed = false,
    ) {
    }

    public function isSuccess(): bool
    {
        return in_array($this->status, ['confirmed', 'pending_approval', 'awaiting_payment'], true);
    }

    public function httpStatus(): int
    {
        if ($this->isSuccess()) {
            return $this->replayed ? 200 : 201;
        }

        return 409;
    }
}
