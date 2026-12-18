<?php

declare(strict_types=1);

namespace App\Booking;

/**
 * The outcome of a booking, cancellation or reschedule attempt.
 *
 * The caller maps `status` to an HTTP code: a created booking or the appointment a
 * reschedule created is 201, a replay of the same request and a cancellation are
 * 200, and every refusal is a 409 with a machine-readable reason.
 */
final readonly class BookingResult
{
    private const SUCCESS_STATUSES = [
        'confirmed',
        'pending_approval',
        'awaiting_payment',
        'cancelled_by_patient',
        'cancelled_by_provider',
        'cancelled_by_platform',
        'rescheduled',
        'rejected',
        'checked_in',
        'in_progress',
        'completed',
        'no_show',
    ];

    public function __construct(
        public string $status,
        public ?string $appointmentId = null,
        public ?string $reason = null,
        public bool $replayed = false,
        public bool $created = false,
        public ?string $reference = null,
    ) {}

    public function isSuccess(): bool
    {
        return in_array($this->status, self::SUCCESS_STATUSES, true);
    }

    public function httpStatus(): int
    {
        if (! $this->isSuccess()) {
            return 409;
        }

        if ($this->replayed || ! $this->created) {
            return 200;
        }

        return 201;
    }
}
