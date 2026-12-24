<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Booking\PatientCancellation;
use App\Http\Controllers\Controller;
use App\Models\User;
use DateTimeImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The signed-in patient's own appointments.
 *
 * Ownership is resolved through `patients.user_id`, so a patient can only ever see
 * rows that belong to them; another patient's appointment is a 404, not a 403,
 * because whether it exists is not theirs to learn.
 */
final class PatientAppointmentController extends Controller
{
    /** The states a visit the patient is still expected at can be in. */
    private const LIVE_STATUSES = ['pending_approval', 'awaiting_payment', 'confirmed', 'checked_in', 'in_progress'];

    public function index(Request $request): JsonResponse
    {
        $user = $this->user($request);
        $past = (string) $request->query('scope', 'upcoming') === 'past';
        $perPage = min(50, max(1, (int) $request->query('per_page', '15')));

        $patientIds = DB::table('patients')->where('user_id', (string) $user->id)->pluck('id')->all();

        if ($patientIds === []) {
            return response()->json(['data' => [], 'meta' => ['total' => 0, 'per_page' => $perPage, 'current_page' => 1]]);
        }

        $page = DB::table('appointments')
            // The visit and what it costs travel together: the app shows "pay at the
            // centre" on the appointment card, so the answer comes in the same call.
            // The service and its category come with it for the same reason: a card that
            // says only "appointment" is not worth showing.
            ->leftJoin('doctor_service_branches as o', 'o.id', '=', 'appointments.offering_id')
            ->leftJoin('provider_services as s', 's.id', '=', 'o.provider_service_id')
            ->leftJoin('service_categories as c', 'c.id', '=', 's.category_id')
            ->leftJoin('payment_obligations as po', 'po.appointment_id', '=', 'appointments.id')
            // The doctor the patient is coming to see: the card and the booking details
            // both draw the face, so the name and the picture come with the visit.
            ->leftJoin('doctor_profiles as dp', 'dp.id', '=', 'appointments.doctor_profile_id')
            ->leftJoin('users as du', 'du.id', '=', 'dp.user_id')
            ->select(
                'appointments.*',
                'dp.photo_url as doctor_photo_url',
                'dp.specialty as doctor_specialty',
                // The speciality the centre gave this doctor, from its own list; the
                // doctor's profile column is the fallback for a profile with none.
                DB::raw('(SELECT sp.name FROM doctor_affiliations a JOIN specialties sp ON sp.id = a.specialty_id WHERE a.doctor_profile_id = appointments.doctor_profile_id AND a.provider_id = o.provider_id ORDER BY a.created_at LIMIT 1) as clinic_specialty'),
                'du.name as doctor_name',
                's.name_ar as service_name_ar',
                's.name_en as service_name_en',
                'c.name as category_name',
                'po.payment_method as payment_method',
                'po.state as payment_state',
            )
            ->whereIn('patient_id', $patientIds)
            // The history is everything the patient is not going to attend: visits
            // whose time has passed, and visits that were moved or cancelled - a moved
            // visit keeps its old time, which may still be ahead, so time alone would
            // hide it from both lists.
            ->when($past, static fn (Builder $query): Builder => $query->where(
                static fn (Builder $inner): Builder => $inner
                    ->where('starts_at', '<', now())
                    ->orWhereNotIn('appointments.status', self::LIVE_STATUSES)
            ))
            // Upcoming is what the patient is going to attend. A visit that was
            // rescheduled, cancelled or never happened is history: it keeps its row and
            // its reason, and it does not sit in the list as a second appointment on a
            // day the patient is not coming.
            ->when(! $past, static fn (Builder $query): Builder => $query
                ->where('starts_at', '>=', now())
                ->whereIn('appointments.status', self::LIVE_STATUSES))
            ->orderBy('starts_at', $past ? 'desc' : 'asc')
            ->paginate($perPage);

        $rows = array_map(static fn (object $row): array => (array) $row, $page->items());
        $ids = array_map(static fn (array $row): string => (string) $row['id'], $rows);

        $withRecord = $this->appointmentsWithRecord($ids);
        $history = $this->rescheduleHistory($ids);

        return response()->json([
            'data' => array_map(
                fn (array $row): array => $this->present($row, $withRecord, $history),
                $rows,
            ),
            'meta' => [
                'total' => $page->total(),
                'per_page' => $page->perPage(),
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
            ],
        ]);
    }

    /**
     * The patient's own cancellation. It is never refused for its timing: inside the
     * window it goes through and is recorded as late. The answer carries the appointment's
     * own resulting status, so the app and the row agree.
     */
    public function cancel(Request $request, string $appointment, PatientCancellation $cancellation): JsonResponse
    {
        $user = $this->user($request);

        $result = $cancellation->cancel($user, $appointment);

        if ($result->isSuccess()) {
            return response()->json(['status' => $result->status, 'appointment_id' => $appointment]);
        }

        $status = $result->reason === 'appointment_not_found' ? 404 : 422;

        return response()->json(['status' => 'refused', 'reason' => $result->reason], $status);
    }

    public function show(Request $request, string $appointment): JsonResponse
    {
        $user = $this->user($request);

        $record = DB::table('appointments as appointments')
            ->join('patients as patients', 'patients.id', '=', 'appointments.patient_id')
            ->leftJoin('doctor_service_branches as o', 'o.id', '=', 'appointments.offering_id')
            ->leftJoin('provider_services as s', 's.id', '=', 'o.provider_service_id')
            ->leftJoin('service_categories as c', 'c.id', '=', 's.category_id')
            ->leftJoin('payment_obligations as po', 'po.appointment_id', '=', 'appointments.id')
            ->leftJoin('doctor_profiles as dp', 'dp.id', '=', 'appointments.doctor_profile_id')
            ->leftJoin('users as du', 'du.id', '=', 'dp.user_id')
            ->where('appointments.id', $appointment)
            ->where('patients.user_id', (string) $user->id)
            ->first([
                'appointments.*',
                'dp.photo_url as doctor_photo_url',
                'dp.specialty as doctor_specialty',
                // The speciality the centre gave this doctor, from its own list; the
                // doctor's profile column is the fallback for a profile with none.
                DB::raw('(SELECT sp.name FROM doctor_affiliations a JOIN specialties sp ON sp.id = a.specialty_id WHERE a.doctor_profile_id = appointments.doctor_profile_id AND a.provider_id = o.provider_id ORDER BY a.created_at LIMIT 1) as clinic_specialty'),
                'du.name as doctor_name',
                's.name_ar as service_name_ar',
                's.name_en as service_name_en',
                'c.name as category_name',
                'po.payment_method as payment_method',
                'po.state as payment_state',
            ]);

        if ($record === null) {
            throw new NotFoundHttpException(__('errors.not_found.appointment'));
        }

        $row = (array) $record;

        return response()->json(['appointment' => $this->present(
            $row,
            $this->appointmentsWithRecord([(string) $row['id']]),
            $this->rescheduleHistory([(string) $row['id']]),
        )]);
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<string, true>  $withRecord
     * @param  array<string, array{at: string, reason: string|null}>  $history
     * @return array<string, mixed>
     */
    private function present(array $row, array $withRecord = [], array $history = []): array
    {
        $id = (string) $row['id'];
        $grace = (int) config('clinic.no_show_grace_minutes', 15);

        return [
            'id' => (string) $row['id'],
            'provider_id' => (string) $row['provider_id'],
            'branch_id' => (string) $row['branch_id'],
            'doctor_profile_id' => (string) $row['doctor_profile_id'],
            'offering_id' => (string) $row['offering_id'],
            'status' => (string) $row['status'],
            // The call centre's own state, which is what the patient reads about a
            // visit that has not happened yet: booked, confirmed, not_confirmed or
            // cancelled. The status above is the booking's life inside the clinic.
            'confirmation_state' => (string) ($row['confirmation_state'] ?? 'booked'),
            'starts_at' => (string) $row['starts_at'],
            'ends_at' => (string) $row['ends_at'],
            'duration_minutes' => (int) $row['duration_minutes'],
            // A price the centre has not set is null, and null is not zero: casting it
            // made an unpriced service look free, and an obligation of zero made it
            // look paid. The screen says "set later" and nothing is charged.
            'price_minor' => $row['price_minor'] === null ? null : (int) $row['price_minor'],
            'currency' => (string) $row['currency'],
            // What the visit was for, as it was called when it was booked: a rename in
            // the catalogue must not rewrite a card the patient already has.
            'service_name' => $this->snapshot($row, 'service_name_snapshot')
                ?? (($row['service_name_ar'] ?? null) === null ? ($row['service_name_en'] ?? null) : (string) $row['service_name_ar']),
            'category' => $this->snapshot($row, 'service_category_snapshot')
                ?? (($row['category_name'] ?? null) === null ? null : (string) $row['category_name']),
            'rescheduled_from_id' => $row['rescheduled_from_id'] === null ? null : (string) $row['rescheduled_from_id'],
            'booking_reference' => $row['booking_reference'] === null ? null : (string) $row['booking_reference'],
            // Cash at the centre unless the visit was sold as an online payment. The
            // wording is the server's, so every screen says the same sentence.
            'payment_method' => $this->paymentMethod($row),
            'payment_status' => $row['payment_state'] === null ? null : (string) $row['payment_state'],
            'payment_note' => $this->paymentNote($row),
            // A visit that was moved is still the patient's record of it, so the history
            // says what became of it and which visit took its place.
            'status_note' => __('app.appointment_status.'.(string) $row['status']),
            'replaced_by_id' => $this->replacedBy((string) $row['status'], $id),
            // A visit that was moved says when, and why, in the patient's own words: the
            // app shows it on the card instead of leaving an unexplained new time.
            'rescheduled_at' => $history[$id]['at'] ?? null,
            'reschedule_reason' => $history[$id]['reason'] ?? null,
            // The last moment the patient can still arrive before the visit is a no-show:
            // the visit's own end plus the grace the deployment is configured with.
            'reschedule_deadline_at' => $this->deadline((string) $row['ends_at'], $grace),
            'grace_minutes' => $grace,
            'has_medical_record' => isset($withRecord[$id]),
            // Who the visit is with. The picture is the same relative path the doctor
            // card and the doctor profile return, under the same name, so the app draws
            // one shape from whichever screen it opened - and null only when the doctor
            // has no picture at all.
            'doctor_name' => ($row['doctor_name'] ?? null) === null ? null : (string) $row['doctor_name'],
            'doctor_specialty' => $this->doctorSpecialty($row),
            'doctor_photo_url' => ($row['doctor_photo_url'] ?? null) === null ? null : (string) $row['doctor_photo_url'],
            'doctor_avatar_url' => ($row['doctor_photo_url'] ?? null) === null ? null : (string) $row['doctor_photo_url'],
        ];
    }

    /**
     * The doctor's speciality on a visit: the centre's own word for it when the visit's
     * centre named one, and the doctor's profile column when it did not.
     *
     * @param  array<string, mixed>  $row
     */
    private function doctorSpecialty(array $row): ?string
    {
        foreach (['clinic_specialty', 'doctor_specialty'] as $key) {
            $value = $row[$key] ?? null;

            if ($value !== null && (string) $value !== '') {
                return (string) $value;
            }
        }

        return null;
    }

    /**
     * Which of these visits already have a clinical note, so a card can offer the record
     * instead of opening an empty screen.
     *
     * @param  array<int, string>  $appointmentIds
     * @return array<string, true>
     */
    private function appointmentsWithRecord(array $appointmentIds): array
    {
        if ($appointmentIds === []) {
            return [];
        }

        $ids = DB::table('medical_records')
            ->whereIn('appointment_id', $appointmentIds)
            ->pluck('appointment_id')
            ->all();

        $map = [];

        foreach ($ids as $id) {
            $map[(string) $id] = true;
        }

        return $map;
    }

    /**
     * The reason for a move, as a person would say it.
     *
     * Rows written before this was fixed carry a machine reference -
     * `rescheduled_to:<uuid>` or `rescheduled_from:<uuid>` - and a patient reading the
     * card must not be shown an identifier. Which visit replaced which is a field of its
     * own (`replaced_by_id`), so the sentence is the person's words or nothing.
     */
    private function humanReason(mixed $reason): ?string
    {
        if (! is_string($reason)) {
            return null;
        }

        $text = (string) preg_replace(
            '/\brescheduled_(?:to|from):[0-9a-fA-F-]{8,}\b/u',
            '',
            $reason,
        );

        $text = trim($text, " \t\n\r\0\x0B:");

        return $text === '' ? null : $text;
    }

    /**
     * When each of these visits was moved, and why.
     *
     * @param  array<int, string>  $appointmentIds
     * @return array<string, array{at: string, reason: string|null}>
     */
    private function rescheduleHistory(array $appointmentIds): array
    {
        if ($appointmentIds === []) {
            return [];
        }

        $rows = DB::table('appointment_status_history')
            ->whereIn('appointment_id', $appointmentIds)
            ->where('to_status', 'rescheduled')
            ->orderBy('occurred_at')
            ->get(['appointment_id', 'occurred_at', 'reason']);

        $map = [];

        foreach ($rows as $row) {
            // The last move wins: a visit that was moved twice reads as its latest move.
            $map[(string) $row->appointment_id] = [
                'at' => (string) $row->occurred_at,
                'reason' => $this->humanReason($row->reason),
            ];
        }

        return $map;
    }

    private function deadline(string $endsAt, int $graceMinutes): string
    {
        return (new DateTimeImmutable($endsAt))->modify('+'.$graceMinutes.' minutes')->format('Y-m-d H:i:s');
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function paymentMethod(array $row): string
    {
        $method = $row['payment_method'] ?? null;

        return is_string($method) && $method !== '' ? $method : 'cash';
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function paymentNote(array $row): string
    {
        return __('app.payment_method.'.$this->paymentMethod($row));
    }

    /** The visit that took this one's place, when this one was moved. */
    private function replacedBy(string $status, string $appointmentId): ?string
    {
        if ($status !== 'rescheduled') {
            return null;
        }

        $successor = DB::table('appointments')
            ->where('rescheduled_from_id', $appointmentId)
            ->orderByDesc('created_at')
            ->value('id');

        return is_string($successor) ? $successor : null;
    }

    private function user(Request $request): User
    {
        /** @var User|null $user */
        $user = $request->user();

        abort_if($user === null, 401);

        return $user;
    }

    /**
     * A value written down at booking time, or null when the row predates the snapshot.
     *
     * @param  array<string, mixed>  $row
     */
    private function snapshot(array $row, string $key): ?string
    {
        $value = $row[$key] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }
}
