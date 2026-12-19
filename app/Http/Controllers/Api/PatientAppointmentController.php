<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Booking\PatientCancellation;
use App\Http\Controllers\Controller;
use App\Models\User;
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
            ->leftJoin('payment_obligations as po', 'po.appointment_id', '=', 'appointments.id')
            ->select('appointments.*', 'po.payment_method as payment_method', 'po.state as payment_state')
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

        return response()->json([
            'data' => array_map(fn (object $row): array => $this->present((array) $row), $page->items()),
            'meta' => [
                'total' => $page->total(),
                'per_page' => $page->perPage(),
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
            ],
        ]);
    }

    /**
     * The patient's own cancellation: refused inside the six hours before the visit.
     */
    public function cancel(Request $request, string $appointment, PatientCancellation $cancellation): JsonResponse
    {
        $user = $this->user($request);

        $result = $cancellation->cancel($user, $appointment);

        if ($result->isSuccess()) {
            return response()->json(['status' => 'cancelled', 'appointment_id' => $appointment]);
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
            ->where('appointments.id', $appointment)
            ->where('patients.user_id', (string) $user->id)
            ->first([
                'appointments.*',
                's.name_ar as service_name_ar',
                's.name_en as service_name_en',
                'c.name as category_name',
                'po.payment_method as payment_method',
                'po.state as payment_state',
            ]);

        if ($record === null) {
            throw new NotFoundHttpException('Appointment not found.');
        }

        return response()->json(['appointment' => $this->present((array) $record)]);
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function present(array $row): array
    {
        return [
            'id' => (string) $row['id'],
            'provider_id' => (string) $row['provider_id'],
            'branch_id' => (string) $row['branch_id'],
            'doctor_profile_id' => (string) $row['doctor_profile_id'],
            'offering_id' => (string) $row['offering_id'],
            'status' => (string) $row['status'],
            'starts_at' => (string) $row['starts_at'],
            'ends_at' => (string) $row['ends_at'],
            'duration_minutes' => (int) $row['duration_minutes'],
            'price_minor' => (int) $row['price_minor'],
            'currency' => (string) $row['currency'],
            'service_name' => ($row['service_name_ar'] ?? null) === null ? ($row['service_name_en'] ?? null) : (string) $row['service_name_ar'],
            'category' => ($row['category_name'] ?? null) === null ? null : (string) $row['category_name'],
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
            'replaced_by_id' => $this->replacedBy((string) $row['status'], (string) $row['id']),
        ];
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
}
