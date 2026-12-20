<?php

declare(strict_types=1);

namespace App\Booking;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * A patient cancelling their own appointment.
 *
 * The state machine stays BookingService's: this adds the one rule the patient
 * portal promises and the clinic desk does not need — a patient may cancel up to
 * six hours before the visit, and after that the clinic is told instead.
 */
final class PatientCancellation
{
    /** The configured window, so a clinic can move it without a deploy. */
    public static function windowHours(): int
    {
        return max(0, (int) config('clinic.cancellation_window_hours', 6));
    }

    public function __construct(private readonly BookingService $bookings) {}

    public function cancel(User $user, string $appointmentId, string $reason = 'patient_request'): BookingResult
    {
        $row = DB::table('appointments as a')
            ->join('patients as p', 'p.id', '=', 'a.patient_id')
            ->where('a.id', $appointmentId)
            ->where('p.user_id', (string) $user->id)
            ->first(['a.provider_id', 'a.starts_at', 'a.status']);

        if ($row === null) {
            return new BookingResult('conflict', null, 'appointment_not_found');
        }

        $startsAt = CarbonImmutable::parse((string) $row->starts_at, 'UTC');

        if ($startsAt->subHours(self::windowHours())->isPast()) {
            return new BookingResult('conflict', null, 'cancellation_window_closed');
        }

        return $this->bookings->cancel(
            (string) $row->provider_id,
            $appointmentId,
            (string) $user->id,
            AppointmentHistory::PATIENT,
            $reason,
        );
    }
}
