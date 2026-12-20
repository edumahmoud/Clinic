<?php

declare(strict_types=1);

namespace App\Booking;

use App\Models\User;
use App\Payments\ObligationService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * A patient cancelling their own appointment.
 *
 * The state machine stays BookingService's. A patient may cancel at any time; inside
 * the clinic's window the cancellation is marked late, which is the record the desk and
 * the doctor read next to the no-shows. Refusing it would lose the slot silently.
 */
final class PatientCancellation
{
    /** The configured window, so a clinic can move it without a deploy. */
    public static function windowHours(): int
    {
        return max(0, (int) config('clinic.cancellation_window_hours', 6));
    }

    public function __construct(
        private readonly BookingService $bookings,
        private readonly ObligationService $obligations,
    ) {}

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

        // Inside the window the cancellation still goes through: a refused patient walks
        // away without telling anyone and the slot is lost in silence. It is recorded as
        // late instead, and that record is what the desk and the doctor decide on.
        $late = $startsAt->subHours(self::windowHours())->isPast();

        $providerId = (string) $row->provider_id;

        $result = $this->bookings->cancel(
            $providerId,
            $appointmentId,
            (string) $user->id,
            AppointmentHistory::PATIENT,
            $reason,
        );

        // A visit that will not happen is not owed. What the patient has not paid is
        // voided so the desk never chases it; what they have paid is not voided under
        // them, it stays on the obligation for the refund desk to return.
        if ($result->status === 'cancelled_by_patient') {
            if ($late) {
                DB::table('appointments')
                    ->where('provider_id', $providerId)
                    ->where('id', $appointmentId)
                    ->update(['late_cancelled_at' => now()]);
            }

            $this->releaseWhatIsOwed($providerId, $appointmentId, (string) $user->id);
        }

        return $result;
    }

    private function releaseWhatIsOwed(string $providerId, string $appointmentId, string $actorUserId): void
    {
        $obligations = DB::table('payment_obligations')
            ->where('provider_id', $providerId)
            ->where('appointment_id', $appointmentId)
            ->get(['id', 'state'])
            ->all();

        foreach ($obligations as $obligation) {
            /** @var array<string, mixed> $row */
            $row = (array) $obligation;
            $id = (string) $row['id'];

            if ((string) $row['state'] === 'void') {
                continue;
            }

            if ($this->obligations->netPaidFor($id) > 0) {
                continue;
            }

            $this->obligations->void($providerId, $id, $actorUserId, 'patient_cancelled');
        }
    }
}
