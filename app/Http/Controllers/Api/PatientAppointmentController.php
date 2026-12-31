<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Booking\BranchTime;
use App\Booking\PatientCancellation;
use App\Booking\VisitOutcome;
use App\Http\Controllers\Controller;
use App\Models\User;
use DateTimeImmutable;
use DateTimeZone;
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
            // Where the patient is going: a card that names the doctor and the service
            // but not the centre leaves them to remember which branch they booked.
            ->leftJoin('branches as b', 'b.id', '=', 'appointments.branch_id')
            ->select(
                'appointments.*',
                'b.name as branch_name',
                'b.address_line as branch_address',
                'b.city as branch_city',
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
                // What the desk decided the visit costs, when the price was not set at
                // booking: the card and the obligation must not tell a patient two
                // different numbers, and a visit priced at the desk was reading as free.
                'po.amount_minor as obligation_amount_minor',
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
        $followUps = $this->followUpsFor($ids);

        return response()->json([
            'data' => array_map(
                fn (array $row): array => $this->present($row, $withRecord, $history, $followUps),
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
            ->leftJoin('branches as b', 'b.id', '=', 'appointments.branch_id')
            ->where('appointments.id', $appointment)
            ->where('patients.user_id', (string) $user->id)
            ->first([
                'appointments.*',
                'b.name as branch_name',
                'b.address_line as branch_address',
                'b.city as branch_city',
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
                'po.amount_minor as obligation_amount_minor',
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
     * Where this visit stands in the queue, and how long that is likely to take.
     *
     * The queue is the people checked in with the same doctor at the same branch on the
     * same clinic day, in the order they arrived. A patient who has not checked in yet
     * holds no place, because the queue is the room and not the diary. The wait adds up
     * the visits ahead, and a visit already in progress counts for what is left of it.
     * When a visit ahead has no duration, the answer says the time is not known instead
     * of guessing a number the patient would plan their day around.
     */
    public function queue(Request $request, string $appointment): JsonResponse
    {
        $user = $this->user($request);

        $visit = DB::table('appointments as appointments')
            ->join('patients as patients', 'patients.id', '=', 'appointments.patient_id')
            ->where('appointments.id', $appointment)
            ->where('patients.user_id', (string) $user->id)
            ->first([
                'appointments.id',
                'appointments.provider_id',
                'appointments.branch_id',
                'appointments.doctor_profile_id',
                'appointments.status',
                'appointments.starts_at',
            ]);

        if ($visit === null) {
            throw new NotFoundHttpException(__('errors.not_found.appointment'));
        }

        $status = (string) $visit->status;
        $here = in_array($status, ['checked_in', 'in_progress'], true);
        $checkedInAt = $this->momentsOf((string) $visit->provider_id, [(string) $visit->id], 'checked_in')[(string) $visit->id] ?? null;

        // Nothing to queue for: the visit is over, or the patient has not arrived.
        if (! $here) {
            return response()->json([
                'appointment_id' => (string) $visit->id,
                'state' => in_array($status, ['completed', 'no_show', 'cancelled', 'rescheduled'], true) ? 'finished' : 'not_waiting',
                'position' => null,
                'waiting_ahead' => null,
                'checked_in_at' => null,
                'estimated_minutes' => null,
                'estimate_basis' => 'not_waiting',
            ]);
        }

        // A visit with no doctor yet has no doctor's queue to be in. The patient is here
        // and that is all that can be said honestly; the desk assigns the doctor.
        if ($visit->doctor_profile_id === null) {
            return response()->json([
                'appointment_id' => (string) $visit->id,
                'state' => $status === 'in_progress' ? 'with_doctor' : 'waiting',
                'position' => null,
                'waiting_ahead' => null,
                'checked_in_at' => $checkedInAt,
                'estimated_minutes' => null,
                'estimate_basis' => 'no_doctor',
            ]);
        }

        $doctorId = (string) $visit->doctor_profile_id;
        $providerId = (string) $visit->provider_id;

        // "Today" is the clinic's day: 01:00 and 23:00 in Cairo belong to the same queue
        // even though they fall either side of midnight in UTC.
        $zone = new DateTimeZone(BranchTime::timezone($providerId, (string) $visit->branch_id));
        $utc = new DateTimeZone('UTC');
        $local = (new DateTimeImmutable((string) $visit->starts_at, $utc))->setTimezone($zone);
        $dayStart = $local->setTime(0, 0, 0)->setTimezone($utc)->format('Y-m-d H:i:s');
        $dayEnd = $local->setTime(23, 59, 59)->setTimezone($utc)->format('Y-m-d H:i:s');

        $rows = DB::table('appointments')
            ->where('provider_id', $providerId)
            ->where('branch_id', (string) $visit->branch_id)
            ->where('doctor_profile_id', $doctorId)
            ->whereIn('status', ['checked_in', 'in_progress'])
            ->where('starts_at', '>=', $dayStart)
            ->where('starts_at', '<=', $dayEnd)
            ->get(['id', 'status', 'starts_at', 'duration_minutes'])
            ->all();

        $ids = array_map(static fn (object $row): string => (string) $row->id, $rows);
        $arrived = $this->momentsOf($providerId, $ids, 'checked_in');
        $began = $this->momentsOf($providerId, $ids, 'in_progress');

        // Arrival order decides the queue. Two people recorded in the same second fall
        // back to the appointment time and then the id, so the order is never random.
        usort($rows, static function (object $left, object $right) use ($arrived): int {
            return [
                $arrived[(string) $left->id] ?? (string) $left->starts_at,
                (string) $left->starts_at,
                (string) $left->id,
            ] <=> [
                $arrived[(string) $right->id] ?? (string) $right->starts_at,
                (string) $right->starts_at,
                (string) $right->id,
            ];
        });

        $index = null;
        foreach ($rows as $place => $row) {
            if ((string) $row->id === (string) $visit->id) {
                $index = $place;
                break;
            }
        }

        if ($index === null) {
            return response()->json([
                'appointment_id' => (string) $visit->id,
                'state' => $status === 'in_progress' ? 'with_doctor' : 'waiting',
                'position' => null,
                'waiting_ahead' => null,
                'checked_in_at' => $checkedInAt,
                'estimated_minutes' => null,
                'estimate_basis' => 'unknown',
            ]);
        }

        if ($status === 'in_progress') {
            return response()->json([
                'appointment_id' => (string) $visit->id,
                'state' => 'with_doctor',
                'position' => $index + 1,
                'waiting_ahead' => $index,
                'checked_in_at' => $checkedInAt,
                'estimated_minutes' => null,
                'estimate_basis' => 'with_doctor',
            ]);
        }

        $minutes = 0;
        $basis = 'known';

        foreach (array_slice($rows, 0, $index) as $ahead) {
            $duration = (int) ($ahead->duration_minutes ?? 0);

            if ($duration <= 0) {
                $basis = 'unknown';
                break;
            }

            if ((string) $ahead->status === 'in_progress') {
                $startedAt = $began[(string) $ahead->id] ?? $arrived[(string) $ahead->id] ?? (string) $ahead->starts_at;
                $elapsed = max(0, intdiv(max(0, time() - (int) strtotime($startedAt.' UTC')), 60));
                $minutes += max(0, $duration - $elapsed);

                continue;
            }

            $minutes += $duration;
        }

        return response()->json([
            'appointment_id' => (string) $visit->id,
            'state' => 'waiting',
            'position' => $index + 1,
            'waiting_ahead' => $index,
            'checked_in_at' => $checkedInAt,
            'estimated_minutes' => $basis === 'known' ? $minutes : null,
            'estimate_basis' => $basis,
        ]);
    }

    /**
     * When each of these visits moved into a status, as the append-only history recorded it.
     *
     * @param  list<string>  $appointmentIds
     * @return array<string, string>
     */
    private function momentsOf(string $providerId, array $appointmentIds, string $status): array
    {
        if ($appointmentIds === []) {
            return [];
        }

        return DB::table('appointment_status_history')
            ->where('provider_id', $providerId)
            ->whereIn('appointment_id', $appointmentIds)
            ->where('to_status', $status)
            ->selectRaw('appointment_id, max(occurred_at) as moment')
            ->groupBy('appointment_id')
            ->pluck('moment', 'appointment_id')
            ->map(static fn ($moment): string => (string) $moment)
            ->all();
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<string, true>  $withRecord
     * @param  array<string, array{at: string, reason: string|null, previous_starts_at?: string}>  $history
     * @return array<string, mixed>
     */
    /**
     * The doctor's follow-up for each of these visits, as the patient reads it.
     *
     * A follow-up the desk cancelled is not sent: the ask was withdrawn, and a card that
     * still said "come back on the 4th" would send a patient to a day nobody expects them
     * on. Waiting, spoken to and booked are all still an answer to "when did he tell me to
     * come back", so they all travel.
     *
     * @param  array<int, string>  $ids
     * @return array<string, array<string, mixed>>
     */
    private function followUpsFor(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $rows = DB::table('follow_ups')
            ->whereIn('appointment_id', $ids)
            ->where('state', '!=', 'cancelled')
            ->orderBy('created_at')
            ->get(['appointment_id', 'due_on', 'note', 'state', 'booked_appointment_id']);

        // The visit a follow-up became, when one was made: the patient's screen reads the
        // day the doctor asked for, and once it is booked it can read the hour it landed
        // on instead of guessing from «لم يُحجز بعد».
        $booked = $rows->pluck('booked_appointment_id')->filter()->unique()->values()->all();
        $startsAt = $booked === []
            ? []
            : DB::table('appointments')->whereIn('id', $booked)->pluck('starts_at', 'id')->all();

        $byVisit = [];

        foreach ($rows as $row) {
            // A visit carries one answer, not a list to choose from: a doctor correcting
            // his own day replaces the ask, so the newest row is the one the patient read.
            $made = $row->booked_appointment_id === null ? null : (string) $row->booked_appointment_id;
            $byVisit[(string) $row->appointment_id] = [
                'due_on' => (string) $row->due_on,
                'note' => $row->note === null ? null : (string) $row->note,
                'state' => (string) $row->state,
                'booked_appointment_id' => $made,
                'booked_starts_at' => $made === null ? null : ($startsAt[$made] ?? null),
            ];
        }

        return $byVisit;
    }

    /**
     * One visit, as the patient's app reads it.
     *
     * @param  array<string, mixed>  $row
     * @param  array<string, mixed>  $withRecord
     * @param  array<string, mixed>  $history
     * @param  array<string, array<string, mixed>>  $followUps
     * @return array<string, mixed>
     */
    private function present(array $row, array $withRecord = [], array $history = [], array $followUps = []): array
    {
        $id = (string) $row['id'];
        $grace = (int) config('clinic.no_show_grace_minutes', 15);

        return [
            'id' => (string) $row['id'],
            'provider_id' => (string) $row['provider_id'],
            'branch_id' => (string) $row['branch_id'],
            // The branch as a place, not an id: the details screen has to say where to
            // go, and the address is the only field a patient can act on.
            'branch_name' => isset($row['branch_name']) ? (string) $row['branch_name'] : null,
            'branch_address' => isset($row['branch_address']) ? (string) $row['branch_address'] : null,
            'branch_city' => isset($row['branch_city']) ? (string) $row['branch_city'] : null,
            'doctor_profile_id' => (string) $row['doctor_profile_id'],
            'offering_id' => (string) $row['offering_id'],
            'status' => (string) $row['status'],
            // The patient's card clears once the visit's own time has passed with nothing
            // recorded; the visit stays in his history either way.
            'needs_outcome' => VisitOutcome::isMissing($row['status'] ?? null, $row['ends_at'] ?? null),
            // The call centre's own state, which is what the patient reads about a
            // visit that has not happened yet: booked, confirmed, not_confirmed or
            // cancelled. The status above is the booking's life inside the clinic.
            'confirmation_state' => (string) ($row['confirmation_state'] ?? 'booked'),
            // The branch's own zone, beside the instant: the app shows the clinic's
            // clock, not the phone's, and it must not have to guess it.
            'branch_timezone' => $this->zoneFor((string) $row['provider_id'], (string) $row['branch_id']),
            'starts_at' => (string) $row['starts_at'],
            'ends_at' => (string) $row['ends_at'],
            'duration_minutes' => (int) $row['duration_minutes'],
            // A price the centre has not set is null, and null is not zero: casting it
            // made an unpriced service look free, and an obligation of zero made it
            // look paid. The screen says "set later" and nothing is charged.
            //
            // A visit priced at the desk carries the obligation's amount: the booking
            // was made without a price, the centre wrote one when the patient arrived,
            // and the card kept saying "set later" beside a real 500.00. The
            // appointment's own price still wins when it has one.
            'price_minor' => $row['price_minor'] !== null
                ? (int) $row['price_minor']
                : (($row['obligation_amount_minor'] ?? null) === null ? null : (int) $row['obligation_amount_minor']),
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
            // The day the doctor asked the patient to come back, with the reason he gave
            // for it. The app's «المتابعة» is this row and nothing else: the doctor is
            // already on the card, so the day and the doctor's own words are what the
            // patient came to read.
            'follow_up' => $followUps[$id] ?? null,
            'replaced_by_id' => $this->replacedBy((string) $row['status'], $id),
            // A visit that was moved says when, and why, in the patient's own words: the
            // app shows it on the card instead of leaving an unexplained new time.
            'rescheduled_at' => $history[$id]['at'] ?? null,
            'reschedule_reason' => $history[$id]['reason'] ?? null,
            // The time the visit came from, when it was moved: the card draws the new
            // time as the thing to read and the old one struck through beneath it.
            'previous_starts_at' => $history[$id]['previous_starts_at'] ?? null,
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
    /** @var array<string, string> */
    private array $zones = [];

    /**
     * A branch's zone, read once per branch per request.
     *
     * The list carries the zone on every row, and a statement per row on the
     * busiest patient screen is a cost with nothing to show for it.
     */
    private function zoneFor(string $providerId, string $branchId): string
    {
        $key = $providerId.'|'.$branchId;

        return $this->zones[$key] ??= BranchTime::timezone($providerId, $branchId);
    }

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
            // A move is the one row whose status did not change: the visit kept the
            // state it had and only its time moved, so the row says confirmed to
            // confirmed and carries the two times in its reason. Rows written before
            // that rule said `rescheduled` instead, and a visit moved back then still
            // reads as moved: both shapes are the same fact, so both are read.
            ->where(function ($query): void {
                $query->where('to_status', 'rescheduled')
                    ->orWhere(function ($kept): void {
                        $kept->whereNotNull('from_status')->whereColumn('from_status', 'to_status');
                    });
            })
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

        // The time the visit came from, in a field of its own: the card strikes it
        // through under the new one, and the sentence above is not something a screen
        // can read back. The move's audit row is where it is kept, because the
        // appointment only remembers where it landed.
        $moves = DB::table('provider_audit_log')
            ->whereIn('entity_id', $appointmentIds)
            ->where('entity_type', 'appointment')
            ->where('action', 'appointment.rescheduled')
            ->orderBy('occurred_at')
            ->get(['entity_id', 'before_state']);

        foreach ($moves as $move) {
            $before = json_decode((string) $move->before_state, true);

            if (! is_array($before) || ! isset($before['starts_at'])) {
                continue;
            }

            $movedId = (string) $move->entity_id;
            $map[$movedId] ??= ['at' => '', 'reason' => null];
            $map[$movedId]['previous_starts_at'] = (string) $before['starts_at'];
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
