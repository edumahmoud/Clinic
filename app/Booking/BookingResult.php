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

    /**
     * The refusals a patient can act on.
     *
     * The words live in the language files, not here: the app, the web and the desk all
     * read the same key, and the patient reads فصحى or the dialect they chose.
     */
    private const SPOKEN = [
        'slot_in_the_past',
        'slot_already_reserved',
        'slot_not_open',
        'slot_not_found',
        'doctor_busy',
        'lock_wait_timeout',
        'deadlock',
        'daily_limit_reached',
        'offering_not_found',
        'offering_not_bookable',
        'service_requires_doctor',
        // The service the desk is booking has no reference letter in the catalogue.
        'service_has_no_letter',
        // A second visit on the same clinic day, which is refused by name and time.
        'already_booked_that_day',
        // A registered patient is bookable by a centre that already holds a visit for them,
        // or while nobody holds one yet; not by a centre that only has their id.
        'patient_not_known_here',
        // A visit outside the centre's own hours: the door is locked, whatever the slot says.
        'outside_branch_hours',
    ];

    public function __construct(
        public string $status,
        public ?string $appointmentId = null,
        public ?string $reason = null,
        public bool $replayed = false,
        public bool $created = false,
        public ?string $reference = null,
        /**
         * The visit already holding that day, when that is why the request was refused.
         *
         * @var array{appointment_id?: string, reference?: string, time?: string}|null
         */
        public ?array $conflict = null,
    ) {}

    public function isSuccess(): bool
    {
        return in_array($this->status, self::SUCCESS_STATUSES, true);
    }

    /** What the app shows under the refusal, when the reason has words. */
    public function message(): ?string
    {
        if ($this->reason === null || ! in_array($this->reason, self::SPOKEN, true)) {
            return null;
        }

        $key = 'app.booking.refusals.'.$this->reason;
        $said = __($key);

        if ($said === $key) {
            return null;
        }

        // A refusal that says "you already have a visit" leaves the person looking for it.
        // The visit it means is carried with the refusal, so the sentence can name it.
        $time = $this->conflict['time'] ?? null;

        return is_string($time) && $time !== ''
            ? str_replace(':time', $time, $said)
            : str_replace(' :time', '', str_replace('(:time)', '', $said));
    }

    public function httpStatus(): int
    {
        if (! $this->isSuccess()) {
            // A slot whose time has passed is the caller sending a stale time, not a
            // race with another booking: 422 says "your input is wrong", not "try again".
            return $this->reason === 'slot_in_the_past' ? 422 : 409;
        }

        if ($this->replayed || ! $this->created) {
            return 200;
        }

        return 201;
    }
}
