<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Authorization\ProviderAccess;
use App\Booking\AppointmentHistory;
use App\Booking\BookingResult;
use App\Booking\BookingService;
use App\Booking\RescheduleRequests;
use App\Http\Controllers\Controller;
use App\Http\Requests\CancelAppointmentRequest;
use App\Http\Requests\CreateAppointmentRequest;
use App\Http\Requests\RescheduleAppointmentRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Booking, cancellation and reschedule over HTTP.
 *
 * The provider is resolved from the slot or the appointment rather than from the
 * URL, because these are the routes a patient uses and a patient has no provider
 * membership. The tenant is still enforced: the caller must be either the patient
 * on the record or an active member of the provider that owns it, and anything
 * else is a 403. The service owns every conflict, so the response codes here are
 * the service's own.
 */
final class AppointmentController extends Controller
{
    public function __construct(private readonly BookingService $bookings) {}

    public function store(CreateAppointmentRequest $request): JsonResponse
    {
        $user = $this->user($request);
        $slotId = (string) $request->string('slot_id');
        $patientId = (string) $request->string('patient_id');

        $slot = DB::table('appointment_slots')->where('id', $slotId)->first();

        if ($slot === null) {
            throw new NotFoundHttpException(__('errors.not_found.slot'));
        }

        /** @var array<string, mixed> $slotRow */
        $slotRow = (array) $slot;
        $providerId = (string) $slotRow['provider_id'];

        $patient = DB::table('patients')->where('id', $patientId)->first();

        if ($patient === null) {
            throw new NotFoundHttpException(__('errors.not_found.patient'));
        }

        /** @var array<string, mixed> $patientRow */
        $patientRow = (array) $patient;
        // Booking for a patient, by the same rule the cancel above already uses: the
        // centre's manager books by role, and everyone else needs the `booking` grant for
        // the branch. The role is the centre's own authority over its diary; a capability
        // is a post somebody was given, and the manager is not one post among them.
        $actorRole = $this->actorRole(
            $user,
            $providerId,
            $patientRow['user_id'] === null ? null : (string) $patientRow['user_id'],
            (string) $slotRow['branch_id'],
            true,
        );

        $result = $this->bookings->book(
            $providerId,
            $slotId,
            $patientId,
            (string) $user->id,
            $request->idempotencyKey(),
            'api',
            $actorRole,
            // The plan item, when the console is booking the next session of a plan: the
            // service refuses a visit that already carries one, and attaches this visit in
            // the same transaction that creates it.
            ($request->input('plan_item_id') === null ? null : (string) $request->input('plan_item_id')),
            ($request->input('kind') === null ? null : (string) $request->input('kind')),
        );

        return $this->respond($result);
    }

    /**
     * Taking a booking at the desk.
     *
     * The patient's own route resolves the provider from the slot and asks for a
     * number that proved itself, because a patient booking for themselves is the
     * person the number belongs to. A member of staff has no such number: their right
     * to take the booking is the grant on the branch the slot belongs to, and it is
     * asked for here, per branch, exactly as confirming a call asks for it.
     */
    public function storeForProvider(CreateAppointmentRequest $request, string $provider): JsonResponse
    {
        $user = $this->user($request);
        $slotId = (string) $request->string('slot_id');
        $patientId = (string) $request->string('patient_id');

        // The slot has to be this centre's: the provider in the URL is the one the
        // grant was checked against, so a slot from another centre is not found here.
        $slot = DB::table('appointment_slots')
            ->where('provider_id', $provider)
            ->where('id', $slotId)
            ->first();

        if ($slot === null) {
            throw new NotFoundHttpException(__('errors.not_found.slot'));
        }

        /** @var array<string, mixed> $slotRow */
        $slotRow = (array) $slot;

        $access = new ProviderAccess((string) $user->id);

        abort_unless(
            $access->hasCapability($provider, 'booking', (string) $slotRow['branch_id']),
            403,
            'booking_capability_required',
        );

        $patient = DB::table('patients')->where('id', $patientId)->first();

        if ($patient === null) {
            throw new NotFoundHttpException(__('errors.not_found.patient'));
        }

        // The booker's post is what the visit records, because both the desk and the phone
        // line book from this same console: without the post the row cannot say whether the
        // patient was on a call or standing at the desk, and the phone confirmation would
        // be offered for a booking that was never a phone call. A member with no post books
        // as the console, which is a desk booking.
        $post = DB::table('provider_memberships')
            ->where('provider_id', $provider)
            ->where('user_id', (string) $user->id)
            ->value('post');

        $channel = is_string($post) && $post !== '' ? $post : 'console';

        // A booking the phone line takes is مؤكد from the moment it exists, because the
        // operator has the patient on the call. Any other post takes it at the desk, and
        // the visit stays محجوز.
        // A session of a treatment plan: the doctor names the item this visit belongs to,
        // and that is the only way a follow-up service becomes bookable from the desk.
        $planItemId = $request->input('plan_item_id');
        $planItemId = is_string($planItemId) && $planItemId !== '' ? $planItemId : null;

        $result = $this->bookings->book(
            $provider,
            $slotId,
            $patientId,
            (string) $user->id,
            $request->idempotencyKey(),
            $channel,
            AppointmentHistory::PROVIDER,
            $planItemId,
            ($request->input('kind') === null ? null : (string) $request->input('kind')),
        );

        return $this->respond($result);
    }

    public function cancel(CancelAppointmentRequest $request, string $appointment): JsonResponse
    {
        $user = $this->user($request);

        /** @var array<string, mixed> $row */
        $row = $this->appointment($appointment);

        // A supervisor runs the centre and may end a visit on its behalf; booking one is
        // the phone line's grant alone, which is why the wider rule is asked for here
        // and nowhere else.
        $actorRole = $this->actorRole(
            $user,
            (string) $row['provider_id'],
            $this->patientUserId((string) $row['patient_id']),
            (string) $row['branch_id'],
            true,
        );

        // Once the call centre has confirmed a visit, ending it is the centre's manager's
        // decision alone: the phone line decided what the call said, and the manager is who
        // answers for the centre after it. The desk keeps its own cancel for the booking
        // that is still waiting for that call, which is the call's own answer.
        if ((string) ($row['confirmation_state'] ?? 'booked') === 'confirmed'
            && ! (new ProviderAccess((string) $user->id))->hasRole((string) $row['provider_id'], 'provider_supervisor')
        ) {
            return response()->json([
                'reason' => 'manager_only',
                'message' => 'إلغاء حجز مؤكد من صلاحية مدير المركز وحده.',
            ], 403);
        }

        // A visit another employee has taken is not silently yours to end either - but
        // the patient on the record may always let their own visit go.
        $owner = $row['confirmation_owner_user_id'] ?? null;
        $patientUserId = $this->patientUserId((string) $row['patient_id']);

        if ($owner !== null
            && (string) $owner !== (string) $user->id
            && $patientUserId !== (string) $user->id
            && ! (new ProviderAccess((string) $user->id))->hasCapability((string) $row['provider_id'], 'staff')
            // A claim is a colleague's hold on the call, not a wall above the centre's
            // manager: the manager ends the visit the call centre already confirmed.
            && ! (new ProviderAccess((string) $user->id))->hasRole((string) $row['provider_id'], 'provider_supervisor')
        ) {
            $holder = (string) DB::table('users')->where('id', (string) $owner)->value('name');

            return response()->json([
                'reason' => 'claimed_by_colleague',
                'message' => (string) __('app.staff.claimed_by_colleague', ['name' => $holder]),
            ], 409);
        }

        $result = $this->bookings->cancel(
            (string) $row['provider_id'],
            $appointment,
            (string) $user->id,
            $actorRole,
            $request->reason(),
            $request->correlationId(),
        );

        return $this->respond($result);
    }

    public function reschedule(RescheduleAppointmentRequest $request, string $appointment): JsonResponse
    {
        $user = $this->user($request);

        /** @var array<string, mixed> $row */
        $row = $this->appointment($appointment);

        // This is the patient's door: whoever else holds an account, a move that
        // arrives here is the patient moving their own visit, and the desk has its own
        // route for the move it makes on the phone. So it is PATIENT, and a caller who
        // is not the patient on the record is refused rather than quietly promoted.
        $patientUserId = $this->patientUserId((string) $row['patient_id']);
        abort_unless(
            $patientUserId !== null && $patientUserId === (string) $user->id,
            403,
            'not_your_visit',
        );
        // The app asks; the centre answers. A patient's move is a request from the moment
        // it is made, and the visit does not shift until a person in the centre agrees -
        // so the time the patient holds stays the time they were told, whatever they pick
        // in the app. The desk's own move is its own route, and it still lands directly.
        $pending = app(RescheduleRequests::class)->request(
            (string) $row['provider_id'],
            $appointment,
            $request->slotId(),
            (string) $user->id,
        );

        $visit = DB::table('appointments')
            ->where('id', $appointment)
            ->first(['starts_at', 'status']);

        return response()->json([
            'request' => $pending,
            'appointment' => [
                'id' => $appointment,
                'starts_at' => $visit->starts_at ?? null,
                'status' => $visit->status ?? null,
            ],
        ], 202);
    }

    /**
     * Moving a visit at the desk.
     *
     * The provider is in the URL, so this is the call centre acting by definition: the
     * grant asked for is the one on the visit's own branch, and the move is the desk's
     * even when the visit happens to be the caller's own.
     */
    public function rescheduleForProvider(RescheduleAppointmentRequest $request, string $provider, string $appointment): JsonResponse
    {
        $user = $this->user($request);

        $row = DB::table('appointments')
            ->where('provider_id', $provider)
            ->where('id', $appointment)
            ->first();

        if ($row === null) {
            throw new NotFoundHttpException(__('errors.not_found.appointment'));
        }

        /** @var array<string, mixed> $visit */
        $visit = (array) $row;

        $access = new ProviderAccess((string) $user->id);

        // The booking grant on the visit's own branch, and the centre's owner beside it:
        // he runs the centre and cannot grant himself anything, so a missing capability
        // must not leave him unable to move a visit.
        abort_unless(
            $access->mayActOnBranch($provider, 'booking', (string) $visit['branch_id']),
            403,
            'booking_capability_required',
        );

        $result = $this->bookings->reschedule(
            $provider,
            $appointment,
            $request->slotId(),
            (string) $user->id,
            AppointmentHistory::PROVIDER,
            $request->correlationId(),
        );

        return $this->respond($result);
    }

    private function respond(BookingResult $result): JsonResponse
    {
        $body = [
            'status' => $result->status,
            'appointment_id' => $result->appointmentId,
            'booking_reference' => $result->reference,
            // How the visit is paid for, and whether it has been. A cash booking is
            // confirmed and unpaid at the same moment: the money is taken at the desk.
            'payment_method' => $this->paymentMethod($result->appointmentId),
            'payment_status' => $this->paymentStatus($result->appointmentId),
            'reason' => $result->reason,
            // The app shows this sentence as it is, so the server owns the wording.
            'message' => $result->message(),
            // When a refusal is about a visit that already holds the day, the row it means
            // travels with it: a screen can name it or offer to open it.
            'conflict' => $result->conflict,
            'replayed' => $result->replayed,
        ];

        return response()->json(
            array_filter($body, static fn (mixed $value): bool => $value !== null),
            $result->httpStatus(),
        );
    }

    private function paymentMethod(?string $appointmentId): ?string
    {
        $method = $this->obligation($appointmentId)['payment_method'] ?? null;

        return is_string($method) ? $method : null;
    }

    private function paymentStatus(?string $appointmentId): ?string
    {
        $state = $this->obligation($appointmentId)['state'] ?? null;

        return is_string($state) ? $state : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function obligation(?string $appointmentId): array
    {
        if ($appointmentId === null || $appointmentId === '') {
            return [];
        }

        $row = DB::table('payment_obligations')->where('appointment_id', $appointmentId)->first();

        return $row === null ? [] : (array) $row;
    }

    private function user(object $request): User
    {
        /** @var User|null $user */
        $user = $request->user();

        abort_if($user === null, 401);

        return $user;
    }

    /**
     * @return array<string, mixed>
     */
    private function appointment(string $appointmentId): array
    {
        $record = DB::table('appointments')->where('id', $appointmentId)->first();

        if ($record === null) {
            throw new NotFoundHttpException(__('errors.not_found.appointment'));
        }

        /** @var array<string, mixed> $row */
        $row = (array) $record;

        return $row;
    }

    private function patientUserId(string $patientId): ?string
    {
        $userId = DB::table('patients')->where('id', $patientId)->value('user_id');

        return is_string($userId) ? $userId : null;
    }

    /**
     * The role the caller acts in, or a 403 when they may act in none.
     *
     * The patient on the record may act for themselves; anyone else must be an
     * active member of the provider that owns the appointment.
     */
    private function actorRole(
        User $user,
        string $providerId,
        ?string $patientUserId,
        string $branchId,
        bool $allowSupervisor = false,
    ): string {
        if ($patientUserId !== null && $patientUserId === (string) $user->id) {
            return AppointmentHistory::PATIENT;
        }

        $access = new ProviderAccess((string) $user->id);

        abort_unless($access->isMember($providerId), 403);

        // Booking for a patient belongs to the people who take bookings: the centre's
        // phone line. That is the `booking` grant, and it is the only way in - the desk's
        // `operations` does not carry it, and neither does the supervisor's role, whose
        // "everything by role" is exactly what this rule must not inherit. The grant is
        // per member and per branch, like every other capability.
        $may = $allowSupervisor
            ? $access->mayActOnBranch($providerId, 'booking', $branchId)
            : $access->hasCapability($providerId, 'booking', $branchId);

        abort_unless($may, 403, 'booking_capability_required');

        return AppointmentHistory::PROVIDER;
    }
}
