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

    /** The refusals a patient can act on, in the words the app puts on screen. */
    private const MESSAGES = [
        'slot_in_the_past' => 'الميعاد ده فات خلاص، اختار ميعاد جاي.',
        'slot_already_reserved' => 'الميعاد ده اتحجز، اختار ميعاد تاني.',
        'slot_not_open' => 'الميعاد ده مش متاح، اختار ميعاد تاني.',
        'slot_not_found' => 'الميعاد ده مش موجود.',
        'doctor_busy' => 'الدكتور مشغول في الوقت ده، اختار ميعاد تاني.',
        // Two callers reached the row in the same instant. Nothing is double booked;
        // one of them simply lost the race and should offer a retry, not an error.
        'lock_wait_timeout' => 'الموعد اتاخد في نفس اللحظة، جرّب تاني.',
        'deadlock' => 'الموعد اتاخد في نفس اللحظة، جرّب تاني.',
        'daily_limit_reached' => 'الدكتور وصل للحد الأقصى من الحجوزات في اليوم ده.',
        'offering_not_found' => 'الخدمة دي مش متاحة للحجز.',
        // The clinic's own rule: two hours is the last moment to move or drop a visit,
        // and after that the phone is the only way to change the doctor's day.
        'reschedule_window_closed' => 'مش ممكن تغيّر الميعاد قبل الزيارة بأقل من ساعتين. كلم المركز.',
        'cancellation_window_closed' => 'مش ممكن تلغي قبل الزيارة بأقل من ساعتين. كلم المركز.',
        // One visit at a time with one doctor: the second booking would be a duplicate
        // the desk has to reconcile, so the patient is asked to cancel the first.
        'already_booked_with_doctor' => 'عندك موعد قادم مع الدكتور ده. الغيه الأول وبعدين احجز.',
        // A booking made too close to the visit is one the clinic cannot plan for.
        'online_booking_too_soon' => 'الحجز أونلاين لازم يكون قبل الموعد بـ٤٨ ساعة على الأقل. لو محتاج أقرب من كده كلم المركز.',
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

    /** What the app shows under the refusal, when the reason has words. */
    public function message(): ?string
    {
        return $this->reason === null ? null : (self::MESSAGES[$this->reason] ?? null);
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
