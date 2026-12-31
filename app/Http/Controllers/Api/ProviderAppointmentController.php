<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Audit\AuditLog;
use App\Authorization\ProviderAccess;
use App\Booking\AppointmentHistory;
use App\Booking\AppointmentLifecycle;
use App\Booking\BookingChannels;
use App\Booking\BookingResult;
use App\Booking\BookingService;
use App\Booking\VisitActions;
use App\Booking\VisitOutcome;
use App\Http\Controllers\Controller;
use App\Http\Requests\AppointmentTransitionRequest;
use App\Models\User;
use App\Notifications\DeskReminder;
use App\Notifications\Outbox;
use App\Payments\ObligationService;
use App\Scheduling\OpeningHours;
use App\Support\DayBounds;
use App\Support\PatientPhoto;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The provider's operational view of its appointments, and the staff transitions.
 *
 * Both live behind the `provider.access` middleware, so the caller is an active
 * member of this provider by the time either method runs; a patient, or a member of
 * another provider, never reaches them.
 */
final class ProviderAppointmentController extends Controller
{
    /** @var array<string, string> */
    private array $ownerNames = [];

    public function __construct(private readonly AppointmentLifecycle $lifecycle) {}

    public function index(Request $request, string $provider): JsonResponse
    {
        $perPage = min(100, max(1, (int) $request->query('per_page', '25')));

        // `from` and `to` are optional days: one day is the desk's list, a week is the
        // schedule grid. The range is inclusive and both ends may be sent, but it is
        // bounded - a list is a day's work, and asking for a year would be asking to
        // read the whole history in one page.
        $this->guardRange($request);
        $from = $request->query('from');
        $to = $request->query('to');

        // The day list and its revision read exactly the same rows: a fingerprint taken
        // over a wider set would tell a screen to refresh for a change it will never show.
        $page = $this->readableQuery($request, $provider)
            ->orderBy('a.starts_at')
            ->paginate($perPage);

        $user = $this->user($request);
        $access = new ProviderAccess((string) $user->id);

        $actor = $this->actor($request);

        // The money side of the page, in two queries rather than two per row.
        $money = $this->moneyFor($provider, array_map(
            static fn (object $row): string => (string) $row->id,
            $page->items(),
        ));

        // The hours and clocks of every branch on this page, in one query.
        $this->warmHours($page->items(), $provider);

        // The face on every row, in one query: a lookup per visit would be a statement
        // per patient, and this is the busiest screen in the console.
        $photoUrls = PatientPhoto::urlsFor(array_map(
            static fn (object $row): string => (string) $row->patient_id,
            $page->items(),
        ));

        // When each patient arrived, and when the doctor began: two queries for the page,
        // because the day list says both on the row and a lookup per row would be a
        // statement per patient on the busiest screen in the console.
        $visitIds = array_map(static fn (object $row): string => (string) $row->id, $page->items());
        $arrived = $this->momentsOf($provider, $visitIds, 'checked_in');
        $began = $this->momentsOf($provider, $visitIds, 'in_progress');

        // One capability lookup per branch on this page, not one per row.
        $confirmByBranch = [];

        foreach ($page->items() as $row) {
            $rowBranch = ((array) $row)['branch_id'] ?? null;
            $key = $rowBranch === null ? '' : (string) $rowBranch;

            if (! array_key_exists($key, $confirmByBranch)) {
                // Whether the row offers the confirmation call is the `calls` grant's, the
                // same grant the claim and confirm routes ask for: a row that says
                // `can.confirm` and a button the server then refuses is worse than no
                // button at all.
                $confirmByBranch[$key] = $access->mayActOnBranch($provider, 'calls', $rowBranch === null ? null : (string) $rowBranch);
            }
        }

        return response()->json([
            'data' => array_map(
                function (object $row) use ($access, $provider, $money, $photoUrls, $actor, $confirmByBranch, $user, $arrived, $began): array {
                    $visit = (array) $row;
                    $key = ($visit['branch_id'] ?? null) === null ? '' : (string) $visit['branch_id'];

                    return $this->present(
                        $visit,
                        $access,
                        $provider,
                        $money,
                        $photoUrls,
                        $actor,
                        $confirmByBranch[$key] ?? false,
                        (string) $user->id,
                        $arrived[(string) $visit['id']] ?? null,
                        $began[(string) $visit['id']] ?? null,
                    );
                },
                $page->items(),
            ),
            'meta' => [
                'total' => $page->total(),
                'per_page' => $page->perPage(),
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
            ],
        ]);
    }

    public function transition(AppointmentTransitionRequest $request, string $provider, string $appointment, string $action): JsonResponse
    {
        $user = $this->user($request);
        $access = new ProviderAccess((string) $user->id);

        $branchId = DB::table('appointments')
            ->where('provider_id', $provider)
            ->where('id', $appointment)
            ->value('branch_id');

        if ($branchId === null && ! DB::table('appointments')->where('provider_id', $provider)->where('id', $appointment)->exists()) {
            throw new NotFoundHttpException(__('errors.not_found.appointment'));
        }

        // The row offers `can.start` and `can.complete` to the visit's own doctor and to
        // nobody else, so the server refuses them to nobody else: a capability is not a
        // licence to move a visit that is not yours. Arriving a patient and recording a
        // no-show stay the desk's work, on the visit's own branch.
        if (in_array($action, ['start', 'complete'], true)) {
            $isTheVisitsDoctor = DB::table('appointments as a')
                ->join('doctor_profiles as d', 'd.id', '=', 'a.doctor_profile_id')
                ->where('a.provider_id', $provider)
                ->where('a.id', $appointment)
                ->where('d.user_id', (string) $user->id)
                ->exists();

            // The owner of the centre runs it: he may start and finish a visit that is
            // not his own, and the history records him as the actor rather than the
            // doctor. A delegate holding operations still may not - this is the visit's
            // doctor's act, and the owner's alone beside him.
            abort_unless(
                $isTheVisitsDoctor || $access->hasRole($provider, 'provider_supervisor'),
                403,
                'not_the_appointment_doctor',
            );
        } else {
            abort_unless(
                $access->mayActOnBranch($provider, 'operations', $branchId === null ? null : (string) $branchId),
                403,
                'branch_scope_forbidden',
            );
        }

        $result = $this->lifecycle->transition(
            $provider,
            $appointment,
            $action,
            (string) $user->id,
            AppointmentHistory::PROVIDER,
            $request->reason(),
            $request->correlationId(),
        );

        return $this->respond($result);
    }

    /**
     * The one tap that says what happened to a visit whose time has passed.
     *
     * The desk's strip asks a person for one answer, and the visit needs three transitions
     * to reach it: arrived, started, finished. Asking the screen to send three requests
     * would leave a visit arrived and never started if the second one failed, so the whole
     * answer is one request and one path through the state machine.
     *
     * Authority is the same as the single transitions it stands for, not wider: recording a
     * no-show is the desk's work on the visit's branch, and saying the patient came is the
     * visit's own doctor's act or the owner's.
     */
    /**
     * The desk reminds a patient of a visit he already has.
     *
     * The same authority that lets the desk record what happened to the visit: it is
     * work on the visit's branch, not the doctor's own act. Nothing is composed here -
     * the notification carries the time, the branch and the doctor, and one tap inside
     * the window sends nothing at all.
     */
    public function remind(Request $request, string $provider, string $appointment, DeskReminder $reminders): JsonResponse
    {
        $user = $this->user($request);
        $access = new ProviderAccess((string) $user->id);

        $branchId = DB::table('appointments')
            ->where('provider_id', $provider)
            ->where('id', $appointment)
            ->value('branch_id');

        if ($branchId === null && ! DB::table('appointments')->where('provider_id', $provider)->where('id', $appointment)->exists()) {
            throw new NotFoundHttpException(__('errors.not_found.appointment'));
        }

        abort_unless(
            $access->mayActOnBranch($provider, 'operations', $branchId === null ? null : (string) $branchId),
            403,
            'branch_scope_forbidden',
        );

        $result = $reminders->send($provider, $appointment, (string) $user->id);

        return response()->json($result);
    }

    public function outcome(Request $request, string $provider, string $appointment): JsonResponse
    {
        $data = $request->validate([
            'outcome' => ['required', 'string', 'in:attended,no_show'],
        ]);

        $user = $this->user($request);
        $access = new ProviderAccess((string) $user->id);

        $row = DB::table('appointments')
            ->where('provider_id', $provider)
            ->where('id', $appointment)
            ->first(['branch_id', 'status']);

        if ($row === null) {
            throw new NotFoundHttpException(__('errors.not_found.appointment'));
        }

        /** @var array<string, mixed> $visit */
        $visit = (array) $row;
        $branchId = $visit['branch_id'] === null ? null : (string) $visit['branch_id'];

        if ((string) $data['outcome'] === 'no_show') {
            abort_unless(
                $access->mayActOnBranch($provider, 'operations', $branchId),
                403,
                'branch_scope_forbidden',
            );

            return $this->respond($this->lifecycle->transition(
                $provider,
                $appointment,
                'no-show',
                (string) $user->id,
                AppointmentHistory::PROVIDER,
            ));
        }

        $isTheVisitsDoctor = DB::table('appointments as a')
            ->join('doctor_profiles as d', 'd.id', '=', 'a.doctor_profile_id')
            ->where('a.provider_id', $provider)
            ->where('a.id', $appointment)
            ->where('d.user_id', (string) $user->id)
            ->exists();

        abort_unless(
            $isTheVisitsDoctor || $access->hasRole($provider, 'provider_supervisor'),
            403,
            'not_the_appointment_doctor',
        );

        // Arriving a patient is the door's act, and this route is the visit's doctor's.
        // A visit still `confirmed` has not been arrived, so there is nothing here to
        // start: the doctor is sent to the desk rather than walked through the arrival.
        if ((string) $visit['status'] === 'confirmed') {
            return response()->json([
                'reason' => 'check_in_at_the_desk',
                'message' => 'الزيارة لسه ما اتعملهاش حضور. الاستقبال بيسجل الحضور والتحصيل، وبعدها الطبيب يبدأ.',
            ], 409);
        }

        // Where the visit stands decides which of the three are still owed: a patient the
        // desk already arrived is not arrived again.
        $steps = match ((string) $visit['status']) {
            'confirmed' => ['check-in', 'start', 'complete'],
            'checked_in' => ['start', 'complete'],
            'in_progress' => ['complete'],
            default => [],
        };

        if ($steps === []) {
            return response()->json([
                'reason' => 'transition_not_allowed',
                'message' => __('refusals.transition_not_allowed'),
            ], 409);
        }

        $result = null;
        foreach ($steps as $action) {
            $result = $this->lifecycle->transition(
                $provider,
                $appointment,
                $action,
                (string) $user->id,
                AppointmentHistory::PROVIDER,
            );

            if (! $result->isSuccess()) {
                return $this->respond($result);
            }
        }

        return $this->respond($result);
    }

    /**
     * One visit of this centre, read the way the list reads it.
     *
     * The desk opens a visit from its row, so the row and the screen behind it must say
     * the same things: the same joins, the same columns, the same names.
     */
    public function show(Request $request, string $provider, string $appointment): JsonResponse
    {
        $user = $this->user($request);

        $row = $this->visitQuery($provider)->where('a.id', $appointment)->first();

        if ($row === null) {
            throw new NotFoundHttpException(__('errors.not_found.appointment'));
        }

        /** @var array<string, mixed> $visit */
        $visit = (array) $row;

        // The branch that matters is the visit's, exactly as on the list.
        //
        // Reading one visit is the same question the list already answers: the desk and
        // the phone line hold `operations`, the supervisor holds the provider, and a
        // doctor reads a visit that is theirs. Requiring `operations` alone shut the
        // doctor out of their own cancelled visit - a visit no live list carries - and
        // the record then opened somebody else's. This is a read: what a person may do
        // to the visit is still decided per action in `can`.
        $access = new ProviderAccess((string) $user->id);
        $actor = $this->actor($request);
        $branchId = isset($visit['branch_id']) ? (string) $visit['branch_id'] : null;
        $ownVisit = $actor['doctor_profile_id'] !== null
            && (string) $actor['doctor_profile_id'] === (string) ($visit['doctor_profile_id'] ?? '');

        abort_unless(
            $ownVisit
                || $access->hasRole($provider, 'provider_supervisor')
                || $access->mayActOnBranch($provider, 'operations', $branchId),
            403,
            'branch_scope_forbidden',
        );

        $money = $this->moneyFor($provider, [(string) $visit['id']]);

        $presented = $this->present(
            $visit,
            new ProviderAccess((string) $user->id),
            $provider,
            $money,
            PatientPhoto::urlsFor([(string) $visit['patient_id']]),
            $this->actor($request),
            null,
            (string) $user->id,
        );

        // The visit's own log, on the visit's own answer: a sheet that draws it from a
        // list cannot show what happened after the list was read, and a row the desk
        // wrote a second ago is exactly the row it needs to see.
        $presented['history'] = $this->historyFor($provider, (string) $visit['id']);

        return response()->json(['data' => $presented]);
    }

    /**
     * The call centre says the patient is coming.
     *
     * This is not the visit's lifecycle - the visit is still a booking and becomes a
     * visit when the desk arrives the patient - so it writes its own column, and the
     * slot stays closed exactly as it was.
     */
    public function confirmBooking(Request $request, string $provider, string $appointment): JsonResponse
    {
        return $this->setConfirmation($request, $provider, $appointment, 'confirmed');
    }

    /**
     * The patient is here, and nobody rang him.
     *
     * The desk records the confirmation it actually has - a person at the door - instead of
     * borrowing the phone state, which would claim a call that never happened.
     */
    public function confirmInPerson(Request $request, string $provider, string $appointment): JsonResponse
    {
        $user = $this->user($request);

        $row = DB::table('appointments')
            ->where('provider_id', $provider)
            ->where('id', $appointment)
            ->first(['id', 'status', 'branch_id', 'confirmation_state', 'booking_reference']);

        if ($row === null) {
            throw new NotFoundHttpException(__('errors.not_found.appointment'));
        }

        /** @var array<string, mixed> $visit */
        $visit = (array) $row;
        $branchId = $visit['branch_id'] === null ? null : (string) $visit['branch_id'];

        // The desk's own grant: the door and the phone line both hold `booking`, and the
        // desk holds `operations`. This is not the call centre's `calls`, because nothing
        // here is a call.
        $access = new ProviderAccess((string) $user->id);

        abort_unless(
            $access->mayActOnBranch($provider, 'booking', $branchId)
                || $access->mayActOnBranch($provider, 'operations', $branchId),
            403,
            'booking_capability_required',
        );

        // A visit still on the books, and only one: a finished visit, an absent patient
        // and a cancelled booking are history, and history is corrected elsewhere. This
        // is the same live set the row's own button is offered on.
        $status = (string) $visit['status'];
        abort_unless(
            in_array($status, ['pending_approval', 'awaiting_payment', 'confirmed', 'checked_in', 'in_progress'], true),
            409,
            'visit_not_live',
        );

        // A cancelled confirmation is the cancellation's own story. Everything else can be
        // recorded honestly here - including `confirmed`, which is the correction of a row
        // that was marked as a phone call it never had.
        $from = (string) ($visit['confirmation_state'] ?? 'booked');

        abort_if($from === 'cancelled', 409, 'confirmation_already_decided');

        $now = now();

        DB::transaction(function () use ($provider, $appointment, $from, $now, $user, $branchId): void {
            $decided = DB::table('appointments')
                ->where('provider_id', $provider)
                ->where('id', $appointment)
                ->where('confirmation_state', $from)
                ->update([
                    'confirmation_state' => 'confirmed_in_person',
                    'confirmation_updated_at' => $now,
                    'confirmation_updated_by_user_id' => (string) $user->id,
                    'updated_at' => $now,
                ]);

            abort_if($decided === 0, 409, 'confirmation_already_decided');

            app(AuditLog::class)->record(
                $provider,
                (string) $user->id,
                null,
                'appointment.confirmation.confirmed_in_person',
                'appointment',
                $appointment,
                ['confirmation_state' => $from],
                ['confirmation_state' => 'confirmed_in_person'],
                $branchId,
            );
        });

        return response()->json([
            'appointment_id' => $appointment,
            'confirmation_state' => 'confirmed_in_person',
            'previous' => $from,
            'booking_reference' => $visit['booking_reference'] === null ? null : (string) $visit['booking_reference'],
        ]);
    }

    /**
     * An employee takes this call.
     *
     * Claiming is explicit and it is the lock: the update carries the state it read - the
     * visit is unclaimed - so two employees pressing استلام on the same row at the same
     * moment cannot both win, and the one that loses is told the call is already someone
     * else's. From then on the visit is on that employee's list and off the shared pool.
     */
    public function claim(Request $request, string $provider, string $appointment): JsonResponse
    {
        $user = $this->user($request);

        $row = DB::table('appointments')
            ->where('provider_id', $provider)
            ->where('id', $appointment)
            ->first(['id', 'branch_id', 'confirmation_state', 'confirmation_owner_user_id', 'booking_reference']);

        if ($row === null) {
            throw new NotFoundHttpException(__('errors.not_found.appointment'));
        }

        /** @var array<string, mixed> $visit */
        $visit = (array) $row;
        $branchId = $visit['branch_id'] === null ? null : (string) $visit['branch_id'];

        $access = new ProviderAccess((string) $user->id);

        // The call is the `calls` grant's, and the centre's owner is the exception:
        // the role is provider-wide, so it passes where a grant is asked for. He is the
        // only person who can administer his centre and he cannot grant himself
        // anything, so a capability he happens not to hold must not lock him out of his
        // own operations with no way back.
        abort_unless($access->mayActOnBranch($provider, 'calls', $branchId), 403, 'calls_capability_required');
        abort_unless((string) ($visit['confirmation_state'] ?? 'booked') === 'booked', 409, 'confirmation_already_decided');

        $now = now();

        $claimed = DB::table('appointments')
            ->where('provider_id', $provider)
            ->where('id', $appointment)
            ->whereNull('confirmation_owner_user_id')
            ->update([
                'confirmation_owner_user_id' => (string) $user->id,
                // When the call was taken, so a supervisor can see how long it has been
                // sitting with somebody and take it over if it has gone stale.
                'confirmation_updated_at' => $now,
                'confirmation_updated_by_user_id' => (string) $user->id,
                'updated_at' => $now,
            ]);

        abort_if($claimed === 0, 409, 'claim_taken');

        app(AuditLog::class)->record(
            $provider,
            (string) $user->id,
            null,
            'appointment.confirmation.claimed',
            'appointment',
            $appointment,
            ['confirmation_owner_user_id' => null],
            ['confirmation_owner_user_id' => (string) $user->id],
            $branchId,
        );

        return response()->json([
            'appointment_id' => $appointment,
            'confirmation_owner_user_id' => (string) $user->id,
            'confirmation_claimed_by_me' => true,
            'booking_reference' => $visit['booking_reference'] === null ? null : (string) $visit['booking_reference'],
        ]);
    }

    /**
     * Giving a call back.
     *
     * The holder hands the visit back to the shared queue, and a manager may hand back
     * one that somebody else has left sitting - a visit that belongs to nobody and is
     * hidden from everybody is worse than one nobody has picked up.
     */
    public function releaseClaim(Request $request, string $provider, string $appointment): JsonResponse
    {
        $user = $this->user($request);

        $row = DB::table('appointments')
            ->where('provider_id', $provider)
            ->where('id', $appointment)
            ->first(['id', 'branch_id', 'confirmation_owner_user_id', 'booking_reference']);

        if ($row === null) {
            throw new NotFoundHttpException(__('errors.not_found.appointment'));
        }

        /** @var array<string, mixed> $visit */
        $visit = (array) $row;
        $owner = $visit['confirmation_owner_user_id'] === null ? null : (string) $visit['confirmation_owner_user_id'];

        abort_if($owner === null, 409, 'not_claimed');

        $branchId = $visit['branch_id'] === null ? null : (string) $visit['branch_id'];

        $access = new ProviderAccess((string) $user->id);

        if ($owner !== (string) $user->id) {
            abort_unless($access->mayActOnBranch($provider, 'staff', $branchId), 403, 'staff_capability_required');
        }

        $now = now();

        $released = DB::table('appointments')
            ->where('provider_id', $provider)
            ->where('id', $appointment)
            ->where('confirmation_owner_user_id', $owner)
            ->update([
                'confirmation_owner_user_id' => null,
                'confirmation_updated_at' => $now,
                'confirmation_updated_by_user_id' => (string) $user->id,
                'updated_at' => $now,
            ]);

        abort_if($released === 0, 409, 'claim_taken');

        app(AuditLog::class)->record(
            $provider,
            (string) $user->id,
            null,
            'appointment.confirmation.released',
            'appointment',
            $appointment,
            ['confirmation_owner_user_id' => $owner],
            ['confirmation_owner_user_id' => null],
            $visit['branch_id'] === null ? null : (string) $visit['branch_id'],
        );

        return response()->json([
            'appointment_id' => $appointment,
            'confirmation_owner_user_id' => null,
            'released' => true,
        ]);
    }

    /**
     * Taking a call from the person holding it.
     *
     * Explicit, and recorded as a change of hands: the previous holder is named in the
     * trail, so the record never pretends the visit was never theirs.
     */
    public function takeOverClaim(Request $request, string $provider, string $appointment): JsonResponse
    {
        $user = $this->user($request);

        $row = DB::table('appointments')
            ->where('provider_id', $provider)
            ->where('id', $appointment)
            ->first(['id', 'branch_id', 'confirmation_state', 'confirmation_owner_user_id', 'booking_reference']);

        if ($row === null) {
            throw new NotFoundHttpException(__('errors.not_found.appointment'));
        }

        /** @var array<string, mixed> $visit */
        $visit = (array) $row;

        $branchId = $visit['branch_id'] === null ? null : (string) $visit['branch_id'];

        $access = new ProviderAccess((string) $user->id);

        abort_unless($access->mayActOnBranch($provider, 'staff', $branchId), 403, 'staff_capability_required');
        abort_unless((string) ($visit['confirmation_state'] ?? 'booked') === 'booked', 409, 'confirmation_already_decided');

        $previous = $visit['confirmation_owner_user_id'] === null ? null : (string) $visit['confirmation_owner_user_id'];
        $now = now();

        $taken = DB::table('appointments')
            ->where('provider_id', $provider)
            ->where('id', $appointment)
            ->when(
                $previous === null,
                static fn ($query) => $query->whereNull('confirmation_owner_user_id'),
                static fn ($query) => $query->where('confirmation_owner_user_id', $previous),
            )
            ->update([
                'confirmation_owner_user_id' => (string) $user->id,
                'confirmation_updated_at' => $now,
                'confirmation_updated_by_user_id' => (string) $user->id,
                'updated_at' => $now,
            ]);

        abort_if($taken === 0, 409, 'claim_taken');

        app(AuditLog::class)->record(
            $provider,
            (string) $user->id,
            null,
            'appointment.confirmation.taken_over',
            'appointment',
            $appointment,
            ['confirmation_owner_user_id' => $previous],
            ['confirmation_owner_user_id' => (string) $user->id],
            $visit['branch_id'] === null ? null : (string) $visit['branch_id'],
        );

        return response()->json([
            'appointment_id' => $appointment,
            'confirmation_owner_user_id' => (string) $user->id,
            'previous_owner_user_id' => $previous,
            'booking_reference' => $visit['booking_reference'] === null ? null : (string) $visit['booking_reference'],
        ]);
    }

    /**
     * The call centre could not confirm: the patient did not answer, or would not say
     * yes. The booking stays, the slot stays closed, and the desk sees it as unconfirmed.
     */
    public function markNotConfirmed(Request $request, string $provider, string $appointment): JsonResponse
    {
        return $this->setConfirmation($request, $provider, $appointment, 'not_confirmed');
    }

    private function setConfirmation(Request $request, string $provider, string $appointment, string $to): JsonResponse
    {
        $user = $this->user($request);

        $row = DB::table('appointments')
            ->where('provider_id', $provider)
            ->where('id', $appointment)
            ->first(['id', 'status', 'branch_id', 'confirmation_state', 'confirmation_owner_user_id', 'booking_reference', 'booking_channel']);

        if ($row === null) {
            throw new NotFoundHttpException(__('errors.not_found.appointment'));
        }

        /** @var array<string, mixed> $visit */
        $visit = (array) $row;
        $branchId = $visit['branch_id'] === null ? null : (string) $visit['branch_id'];

        // The call is the `calls` grant's on the visit's own branch. A provider-wide
        // supervisor passes without the grant: he is the only person who administers his
        // centre and he cannot grant himself anything, so a capability he does not hold
        // must not lock the owner out of his own operations. A delegate still needs the
        // grant on that branch.
        $access = new ProviderAccess((string) $user->id);

        abort_unless(
            $access->mayActOnBranch($provider, 'calls', $branchId),
            403,
            'calls_capability_required',
        );

        // A booking the desk took in person was never a phone call, so there is no call
        // for the call centre to record: it stays محجوز. The patient's own bookings and
        // the phone line's own are what this route is for.
        abort_unless(
            ! BookingChannels::takenAtDesk(isset($visit['booking_channel']) ? (string) $visit['booking_channel'] : null),
            409,
            'phone_confirmation_needs_a_phone_booking',
        );

        $status = (string) $visit['status'];
        abort_if(
            in_array($status, ['cancelled_by_patient', 'cancelled_by_provider', 'cancelled_by_platform', 'expired', 'rescheduled'], true),
            409,
            'visit_not_live',
        );

        // A booking is decided once. The three buttons answer a `booked` visit; a visit
        // the call centre already decided is not re-decided, and a cancellation is its own
        // route. This is the rule the compare-and-set below then holds under a race.
        abort_unless((string) ($visit['confirmation_state'] ?? 'booked') === 'booked', 409, 'confirmation_already_decided');

        // The call belongs to the employee who claimed it. An unclaimed visit is nobody's
        // yet, and one claimed by a colleague is theirs.
        $owner = ($visit['confirmation_owner_user_id'] ?? null) === null ? null : (string) $visit['confirmation_owner_user_id'];

        if ($owner === null) {
            abort(409, 'claim_required');
        }

        // A call that belongs to a colleague is not silently yours. Only somebody who
        // can manage the team may act on it, and even then the takeover is its own
        // explicit act - so the holder is never left believing they still own it.
        if ($owner !== (string) $user->id && ! $access->mayActOnBranch($provider, 'staff', $branchId)) {
            $holder = (string) DB::table('users')->where('id', $owner)->value('name');

            return response()->json([
                'reason' => 'claimed_by_colleague',
                'message' => (string) __('app.staff.claimed_by_colleague', ['name' => $holder]),
            ], 409);
        }

        $from = (string) ($visit['confirmation_state'] ?? 'booked');
        $now = now();

        // The decision is a compare-and-set, not a plain write: the state we read must
        // still be the state in the row when we write, so two employees who press a
        // button on the same visit at the same moment cannot both win. The one that
        // loses writes nothing and is told the call is already recorded.
        // The write, its audit row and the patient's message are one act: a message about
        // a decision that rolled back would tell a patient their visit is confirmed when
        // the row still says nobody called, and a decision nobody hears about leaves the
        // patient waiting for a call that already happened.
        DB::transaction(function () use ($provider, $appointment, $from, $to, $now, $user, $branchId): void {
            $decided = DB::table('appointments')
                ->where('provider_id', $provider)
                ->where('id', $appointment)
                ->where('confirmation_state', $from)
                ->update([
                    'confirmation_state' => $to,
                    'confirmation_updated_at' => $now,
                    'confirmation_updated_by_user_id' => (string) $user->id,
                    'updated_at' => $now,
                ]);

            abort_if($decided === 0, 409, 'confirmation_already_decided');

            app(AuditLog::class)->record(
                $provider,
                (string) $user->id,
                null,
                'appointment.confirmation.'.$to,
                'appointment',
                $appointment,
                ['confirmation_state' => $from],
                ['confirmation_state' => $to],
                $branchId,
            );

            // Only the yes is a message. «لم يرد» is not something to push at somebody who
            // did not answer the phone; what it does is end the booking, below.
            if ($to === 'confirmed') {
                Outbox::recordConfirmation($provider, $appointment, 'staff', (string) $user->id);
            }
        });

        // The owner's decision (2026-12-27): a call nobody answered ends the booking.
        // The visit is off the books, the slot goes back to the pool so somebody else can
        // take it, and the visit is read in the archive with the reason it ended - not
        // left holding a time nobody is coming to. The cancellation is the product's own
        // path, so capacity, the ledger and the patient's notice follow the same rules as
        // every other cancellation.
        $state = $to;

        if ($to === 'not_confirmed') {
            app(BookingService::class)->cancel(
                $provider,
                $appointment,
                (string) $user->id,
                'provider',
                'no_answer',
            );

            $state = (string) DB::table('appointments')->where('provider_id', $provider)->where('id', $appointment)->value('confirmation_state');
        }

        return response()->json([
            'appointment_id' => $appointment,
            'confirmation_state' => $state,
            'previous' => $from,
            'booking_reference' => $visit['booking_reference'] === null ? null : (string) $visit['booking_reference'],
        ]);
    }

    /**
     * The statuses the request asked for.
     *
     * A visit has one state, and a queue is a question about several of them at once:
     * the desk's list is what has not ended and has not gone in to the doctor. One value
     * still works exactly as before; a comma-separated list or an array asks the same
     * question about a set, so the console does not have to make four requests and stitch
     * them together - which is how two screens end up disagreeing about one visit.
     *
     * @return array<int, string>
     */
    private function statusFilter(Request $request): array
    {
        $raw = $request->query('status');

        $values = match (true) {
            is_array($raw) => $raw,
            is_string($raw) => explode(',', $raw),
            default => [],
        };

        $clean = array_map(
            static fn ($one): string => is_string($one) ? trim($one) : '',
            $values,
        );

        return array_values(array_unique(array_filter($clean, static fn (string $one): bool => $one !== '')));
    }

    /**
     * Every row the visit's log holds, oldest first, as a screen reads it.
     *
     * A move is the row whose state did not change: it says confirmed to confirmed and
     * carries the two times in its reason, so nothing here claims a transition that never
     * happened.
     *
     * @return list<array<string, mixed>>
     */
    private function historyFor(string $providerId, string $appointmentId): array
    {
        $rows = DB::table('appointment_status_history as h')
            ->leftJoin('users as u', 'u.id', '=', 'h.actor_user_id')
            ->where('h.provider_id', $providerId)
            ->where('h.appointment_id', $appointmentId)
            ->orderBy('h.occurred_at')
            ->get([
                'h.from_status',
                'h.to_status',
                'h.reason',
                'h.actor_role',
                'h.occurred_at',
                'u.name as actor_name',
            ]);

        $history = [];

        foreach ($rows as $row) {
            $from = $row->from_status === null ? null : (string) $row->from_status;
            $to = (string) $row->to_status;

            $history[] = [
                'from_status' => $from,
                'to_status' => $to,
                // A row that did not change the state is a note on the visit, not a
                // transition: the sheet prints its reason and no arrow.
                'moved' => $from !== null && $from === $to,
                'reason' => $row->reason === null ? null : (string) $row->reason,
                'actor_role' => $row->actor_role === null ? null : (string) $row->actor_role,
                'actor_name' => $row->actor_name === null ? null : (string) $row->actor_name,
                'at' => (string) $row->occurred_at,
            ];
        }

        return $history;
    }

    /**
     * The states a list never shows unless it asked for them by name.
     *
     * A visit that moved is not a second visit: the row the move left behind keeps its
     * old time and the word `rescheduled`, and drawing it put the same patient in the
     * day's work twice - which is what he saw on his own grid, an 8:00 and a 9:00 for one
     * person. A cancelled or expired row is the same kind of history. Asking for one of
     * these states by name still returns it, because the screens that read history do
     * exactly that.
     */
    /**
     * What the appointment views leave out unless the request names it.
     *
     * A no-show is here for the reason a cancellation is: the visit did not happen, so it
     * is not part of the day, the board or the calendar. It stays readable when a request
     * asks for it by name (`status=no_show`), which is how the archive will read it - a
     * record to settle a dispute, not a row to work from.
     */
    private const HISTORY_ONLY = ['rescheduled', 'expired', 'cancelled_by_patient', 'cancelled_by_provider', 'cancelled_by_platform', 'no_show'];

    /**
     * `from`/`to` are days, both ends optional, and a list is bounded: a screen asks for
     * a day or a week, never for the whole history in one page.
     */
    private function guardRange(Request $request): void
    {
        $from = $request->query('from');
        $to = $request->query('to');

        if (! is_string($from) || ! is_string($to) || $from === '' || $to === '') {
            return;
        }

        $start = DateTimeImmutable::createFromFormat('!Y-m-d', $from);
        $end = DateTimeImmutable::createFromFormat('!Y-m-d', $to);

        if ($start === false || $end === false) {
            abort(response()->json(['reason' => 'range_invalid'], 422));
        }

        if ($end < $start) {
            abort(response()->json(['reason' => 'range_out_of_order'], 422));
        }

        if ($start->diff($end)->days > 31) {
            abort(response()->json(['reason' => 'range_too_wide'], 422));
        }
    }

    /**
     * The instant the centre's own today began, in UTC.
     *
     * A visit belongs to the day it happens on where the centre stands, not where the
     * server is. A branch further east begins its day first, so the earliest of them is
     * taken: a visit stays in the day it belongs to until every branch has left that day.
     */
    private function startOfTodayUtc(string $provider): string
    {
        return DayBounds::startOfToday($provider);
    }

    /**
     * The rows this member may read, with the filters the request asked for.
     *
     * One place, because the day list and its revision must answer about exactly the
     * same rows.
     */
    private function readableQuery(Request $request, string $provider, ?bool $archive = null): Builder
    {
        // The archive is what is over: a visit whose day has ended, and one the centre
        // closed as a no-show. Everything a person works reads the same query with the
        // archive off, which is why hiding it here hides it on every screen at once.
        $archive ??= $request->boolean('archive');
        $startOfToday = $this->startOfTodayUtc($provider);

        $statuses = $this->statusFilter($request);
        $doctor = $request->query('doctor');
        $from = $request->query('from');
        $to = $request->query('to');
        $branch = $request->query('branch_id');
        $search = $request->query('q');
        $confirmation = $request->query('confirmation_state');
        $owner = $request->query('confirmation_owner');
        $patient = $request->query('patient_id');

        $user = $this->user($request);
        $access = new ProviderAccess((string) $user->id);

        // The centre's visits are the centre's: a doctor reads a colleague's visit as
        // well as their own, at centre level and across branches, because the patient is
        // the same patient whoever they saw (owner, 2026-12-30). Naming a doctor is a
        // filter, not a refusal: asking for a colleague's day answers with it. What a
        // doctor may *do* to a visit they did not hold is still decided per action, in
        // `can`, and the record stays read-only for them.
        $actor = $this->actor($request);
        $isSupervisor = $access->hasRole($provider, 'provider_supervisor');
        $isDoctor = $actor['doctor_profile_id'] !== null && ! $isSupervisor;

        // Who reads the day at all, and who reads it across branches, are two questions.
        // The first is the grant: the desk and the phone line work the list, the manager
        // holds everything, a doctor reads their own visits, and the accountant's money
        // panel hangs off the same rows. A member who holds none of those reads nothing
        // here, however wide their membership is - a role label alone is not a grant.
        $readsTheDay = $isSupervisor
            || $isDoctor
            || $access->isReadOnly($provider)
            || $access->hasCapabilityOnAnyBranch($provider, 'operations')
            || $access->hasCapabilityOnAnyBranch($provider, 'booking');

        abort_unless($readsTheDay, 403, 'list_capability_required');

        // The second question is the branch. A member whose `operations` grant is
        // branch-scoped reads one branch at a time: without a branch the list would show
        // branches they cannot work in. A doctor reading their own visits has already
        // been narrowed to themselves, so the operations grant the desk holds is not
        // asked of them. The call centre works the whole day's list, so the booking grant
        // reads it provider-wide the way operations does: narrowing it to a branch would
        // leave the person on the phone unable to see the patients they must call.
        // A member whose grants are held provider-wide names no branch, because there is
        // none to name: the memberships answer already calls them provider_wide, and
        // refusing them for want of a branch contradicted it.
        $providerWide = $isSupervisor
            || $isDoctor
            || $access->isReadOnly($provider)
            || $access->hasCapability($provider, 'operations')
            || $access->hasCapability($provider, 'booking')
            || $access->isProviderWide($provider);

        // A call is one employee's from the moment they take it, and the rule lives
        // here rather than in the browser: someone whose only way into this list is the
        // phone line reads the pool and their own calls, and a row a colleague already
        // took never reaches them at all. The desk keeps the whole day - it has to know
        // who is calling whom - so this narrows the booking grant alone.
        $bookingOnly = ! $isSupervisor
            && ! $isDoctor
            && ! $access->hasCapabilityOnAnyBranch($provider, 'operations')
            && $access->hasCapabilityOnAnyBranch($provider, 'booking');

        if (! $providerWide && (! is_string($branch) || $branch === '')) {
            abort(response()->json(['reason' => 'branch_scope_required'], 403));
        }

        // A branch the request names is a branch the member must hold the grant in: a
        // grant made for one branch never reads another's day. A member who already
        // reads the whole centre is narrowing their own read, not widening it.
        if (is_string($branch) && Str::isUuid($branch)) {
            abort_unless(
                $providerWide
                || $access->hasCapability($provider, 'operations', $branch)
                || $access->hasCapability($provider, 'booking', $branch),
                403,
                'branch_scope_forbidden',
            );
        }

        // The list is what the front desk works from, so it carries the names behind
        // the identifiers: a row of UUIDs cannot be read at a counter. The joins are
        // left joins on the same provider's own rows; the money columns are not read
        // here, so this cannot disagree with the ledger.
        // One patient's visits at this centre: the patient screen reads the same rows the
        // desk works, so its history cannot disagree with the day list.
        $bounds = DayBounds::range($provider, is_string($from) ? $from : null, is_string($to) ? $to : null);

        $query = $this->visitQuery($provider)
            ->when(
                is_string($patient) && Str::isUuid($patient),
                static fn (Builder $query): Builder => $query->where('a.patient_id', $patient)
            )
            ->when(
                $statuses !== [],
                static fn (Builder $query): Builder => $query->whereIn('a.status', $statuses),
                // The archive reads the closed states by definition, so it is the one
                // list that does not drop them.
                static fn (Builder $query): Builder => $archive
                    ? $query
                    : $query->whereNotIn('a.status', self::HISTORY_ONLY),
            )
            ->when(
                $archive,
                static fn (Builder $query): Builder => $query->where(static function (Builder $inner) use ($startOfToday): void {
                    $inner->where('a.status', 'no_show')
                        ->orWhere('a.starts_at', '<', $startOfToday)
                        // A booking the phone line could not reach is cancelled, not held:
                        // it belongs in the archive the day it ends, whatever day it was for.
                        ->orWhereExists(static function ($exists): void {
                            $exists->select(DB::raw('1'))
                                ->from('appointment_status_history as hh')
                                ->whereColumn('hh.appointment_id', 'a.id')
                                ->where('hh.reason', 'no_answer');
                        });
                }),
                static fn (Builder $query): Builder => $query->where('a.starts_at', '>=', $startOfToday),
            )
            ->when(is_string($doctor) && $doctor !== '', static fn (Builder $query): Builder => $query->where('a.doctor_profile_id', $doctor))
            ->when(is_string($branch) && $branch !== '', static fn (Builder $query): Builder => $query->where('a.branch_id', $branch))
            ->when(
                is_string($confirmation) && $confirmation !== '',
                static fn (Builder $query): Builder => $query->where('a.confirmation_state', $confirmation)
            )
            // `confirmation_owner=me` is the employee's own list; `none` is the shared pool
            // nobody has claimed.
            ->when(
                is_string($owner) && $owner === 'me',
                static fn (Builder $query): Builder => $query->where('a.confirmation_owner_user_id', (string) $user->id)
            )
            ->when(
                is_string($owner) && $owner === 'none',
                static fn (Builder $query): Builder => $query->whereNull('a.confirmation_owner_user_id')
            )
            // One named employee's calls are the manager's filter. A member of the phone
            // line who names a colleague is refused rather than answered with a list that
            // quietly means something else: the three filters they are given are the
            // pool, everything they may see, and their own, and a fourth one invented in
            // the query string must not become a way to read a colleague's load.
            ->when(
                is_string($owner) && Str::isUuid($owner),
                function (Builder $query) use ($owner, $isSupervisor): void {
                    abort_unless($isSupervisor, response()->json(['reason' => 'claim_filter_forbidden'], 403));

                    $query->where('a.confirmation_owner_user_id', $owner);
                }
            )
            // The pool plus my own calls. Not a filter the client may drop: a colleague's
            // call is not in this employee's answer, whatever the query string says.
            ->when(
                $bookingOnly,
                static fn (Builder $query): Builder => $query->where(function (Builder $inner) use ($user): void {
                    $inner->whereNull('a.confirmation_owner_user_id')
                        ->orWhere('a.confirmation_owner_user_id', (string) $user->id);
                })
            )
            // `from` and `to` are days as the centre lives them, not days in Greenwich:
            // the console asks for the branch's own date, and between midnight and two in
            // the morning a UTC reading of that date loses the visits already booked.
            ->when($bounds !== null, static fn (Builder $query): Builder => $query->where('a.starts_at', '>=', $bounds[0]))
            ->when($bounds !== null && $to !== null, static fn (Builder $query): Builder => $query->where('a.starts_at', '<=', $bounds[1]))
            // A counter search: the patient's name, or the booking reference they
            // read out. Wildcards in the term are escaped so a name cannot widen it.
            ->when(is_string($search) && trim($search) !== '', function (Builder $query) use ($search): void {
                $term = '%'.addcslashes(trim($search), '\\%_').'%';
                $query->where(function (Builder $inner) use ($term): void {
                    $inner->where('pt.display_name', 'like', $term)
                        ->orWhere('a.booking_reference', 'like', $term);
                });
            });

        return $query;
    }

    /**
     * The archive: the visits that are over.
     *
     * A visit whose day has ended, and one the centre closed as a no-show, leave every
     * list a person works - the day, the call queue, the confirmed list, the app - and
     * are read here instead, by the manager and the phone line. The row answers the five
     * questions the owner asked for: when it was booked, when it was meant to happen,
     * whether anyone rang, and who closed it, when, and why.
     */
    public function archive(Request $request, string $provider): JsonResponse
    {
        $perPage = min(100, max(1, (int) $request->query('per_page', '25')));
        $this->guardRange($request);

        // The archive belongs to the manager and the phone line: a record of visits that
        // are over is not a working list, and the doctor's screens and the desk do not
        // open it.
        $access = new ProviderAccess((string) $this->user($request)->id);

        abort_unless(
            $access->hasRole($provider, 'provider_supervisor') || $access->hasCapabilityOnAnyBranch($provider, 'calls'),
            response()->json(['reason' => 'archive_forbidden'], 403),
        );

        $page = $this->readableQuery($request, $provider, true)
            ->orderByDesc('a.starts_at')
            ->paginate($perPage);

        $ids = array_map(static fn (object $row): string => (string) $row->id, $page->items());

        // Who closed it, when, and why: the last no-show the centre recorded for the visit.
        $closures = $ids === [] ? collect() : DB::table('appointment_status_history as h')
            ->leftJoin('users as u', 'u.id', '=', 'h.actor_user_id')
            ->where('h.provider_id', $provider)
            ->whereIn('h.appointment_id', $ids)
            ->where(static function ($inner): void {
                $inner->where('h.to_status', 'no_show')->orWhere('h.reason', 'no_answer');
            })
            ->orderBy('h.occurred_at')
            ->get(['h.appointment_id', 'h.occurred_at', 'h.reason', 'h.actor_role', 'h.to_status', 'u.name as actor_name'])
            ->keyBy('appointment_id');

        // Who made the confirmation call, in one query for the page.
        $callerIds = collect($page->items())
            ->map(static fn (object $row): string => (string) (((array) $row)['confirmation_updated_by_user_id'] ?? ''))
            ->filter(static fn (string $id): bool => $id !== '')
            ->unique()
            ->values();

        $callerNames = $callerIds->isEmpty()
            ? collect()
            : DB::table('users')->whereIn('id', $callerIds->all())->pluck('name', 'id');

        $rows = array_map(static function (object $row) use ($closures, $callerNames): array {
            $visit = (array) $row;
            $closure = $closures->get((string) $visit['id']);
            $callerId = (string) ($visit['confirmation_updated_by_user_id'] ?? '');
            $state = (string) ($visit['confirmation_state'] ?? 'booked');
            $noAnswer = $closure !== null && $closure->reason === 'no_answer';
            $closed = $visit['status'] === 'no_show';

            return [
                'id' => (string) $visit['id'],
                'booking_reference' => $visit['booking_reference'] === null ? null : (string) $visit['booking_reference'],
                'patient' => [
                    'id' => $visit['patient_id'] === null ? null : (string) $visit['patient_id'],
                    'name' => $visit['patient_name'] === null ? null : (string) $visit['patient_name'],
                    'phone' => $visit['patient_phone'] === null ? null : (string) $visit['patient_phone'],
                ],
                'doctor' => [
                    'id' => $visit['doctor_profile_id'] === null ? null : (string) $visit['doctor_profile_id'],
                    'name' => $visit['doctor_name'] === null ? null : (string) $visit['doctor_name'],
                ],
                'branch' => [
                    'id' => $visit['branch_id'] === null ? null : (string) $visit['branch_id'],
                    'name' => $visit['branch_name'] === null ? null : (string) $visit['branch_name'],
                ],
                'starts_at' => (string) $visit['starts_at'],
                'ends_at' => $visit['ends_at'] === null ? null : (string) $visit['ends_at'],
                'booked_at' => $visit['created_at'] === null ? null : (string) $visit['created_at'],
                'outcome' => $noAnswer ? 'no_answer' : ($closed ? 'no_show' : 'passed'),
                'status' => (string) $visit['status'],
                'confirmation_state' => $state,
                'called' => $state !== 'booked',
                'called_at' => $visit['confirmation_updated_at'] === null ? null : (string) $visit['confirmation_updated_at'],
                'called_by' => $callerId === '' ? null : ($callerNames[$callerId] ?? null),
                'closed_at' => $closure === null ? null : (string) $closure->occurred_at,
                'closed_by' => $closure === null ? null : $closure->actor_name,
                'closed_role' => $closure === null ? null : $closure->actor_role,
                'closed_reason' => $closure === null ? null : $closure->reason,
            ];
        }, $page->items());

        return response()->json([
            'data' => $rows,
            'meta' => [
                'total' => $page->total(),
                'page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
            ],
        ]);
    }

    /**
     * What changed in this day since the screen last asked.
     *
     * The call centre polls while it works, and a poll that carries every row every
     * three seconds costs what opening the screen costs. This answers with one short
     * token instead: how many rows, when the last one was written, and a checksum of the
     * fields a screen draws. The rows themselves are fetched only when the token moves.
     */
    public function revision(Request $request, string $provider): JsonResponse
    {
        $row = $this->readableQuery($request, $provider)
            ->cloneWithout(['columns'])
            ->selectRaw('count(*) as rows_count, coalesce(max(a.updated_at), \'\') as last_write')
            // The money on the visit is part of what a screen draws, so it is part of the
            // token: a payment writes the ledger and not the appointment row, and a token
            // built from the appointment alone stood still while the desk's row changed.
            ->selectRaw("coalesce(sum(crc32(concat_ws('|', a.id, a.status, coalesce(a.confirmation_state, ''), coalesce(a.confirmation_owner_user_id, ''), coalesce((select po.state from payment_obligations po where po.appointment_id = a.id order by po.created_at desc limit 1), '')))), 0) as stamp")
            ->first();

        $rows = (int) ($row->rows_count ?? 0);
        $stamp = (string) ($row->stamp ?? '0');
        $lastWrite = (string) ($row->last_write ?? '');

        return response()->json([
            'revision' => $rows.':'.$stamp.':'.$lastWrite,
            'rows' => $rows,
        ]);
    }

    private function visitQuery(string $provider): Builder
    {
        return DB::table('appointments as a')
            ->leftJoin('patients as pt', 'pt.id', '=', 'a.patient_id')
            ->leftJoin('users as pu', 'pu.id', '=', 'pt.user_id')
            ->leftJoin('doctor_profiles as dp', 'dp.id', '=', 'a.doctor_profile_id')
            ->leftJoin('users as du', 'du.id', '=', 'dp.user_id')
            ->leftJoin('branches as b', 'b.id', '=', 'a.branch_id')
            ->join('providers as pr', 'pr.id', '=', 'a.provider_id')
            ->leftJoin('doctor_service_branches as o', 'o.id', '=', 'a.offering_id')
            ->leftJoin('provider_services as s', 's.id', '=', 'o.provider_service_id')
            ->leftJoin('service_categories as c', 'c.id', '=', 's.category_id')
            ->where('a.provider_id', $provider)
            ->select([
                'a.*',
                'pt.display_name as patient_name',
                DB::raw('COALESCE(pt.phone, pu.phone) as patient_phone'),
                'du.name as doctor_name',
                'b.name as branch_name',
                'b.timezone as branch_timezone',
                'pr.country_code',
                's.name_ar as service_name_ar',
                's.name_en as service_name_en',
                // «جاي ليه»: the service, the category it sits in, and the price the
                // visit was booked at - the price on the row, not today's catalogue.
                's.category_id as category_id',
                'c.name as category_name',
                // What is owed on the visit, for the desk that collects before the
                // doctor starts: one subquery, so a row never multiplies.
                DB::raw('(select po.state from payment_obligations po where po.appointment_id = a.id order by po.created_at desc limit 1) as payment_state'),
            ]);
    }

    private function respond(BookingResult $result): JsonResponse
    {
        $body = [
            'status' => $result->status,
            'appointment_id' => $result->appointmentId,
            'booking_reference' => $result->reference,
            'reason' => $result->reason,
        ];

        return response()->json(
            array_filter($body, static fn (mixed $value): bool => $value !== null),
            $result->httpStatus(),
        );
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    /**
     * The caller's own doctor profile, when they have one.
     *
     * A visit is started and completed by its own doctor, so the row needs to know
     * whether the caller is that doctor - the profile id, never a role name.
     *
     * @return array{doctor_profile_id: string|null}
     */
    private function actor(Request $request): array
    {
        $user = $this->user($request);

        $profileId = DB::table('doctor_profiles')
            ->where('user_id', (string) $user->id)
            ->value('id');

        return ['doctor_profile_id' => is_string($profileId) ? $profileId : null];
    }

    /**
     * The money side of a page of visits.
     *
     * The latest obligation of each visit, and the net the ledger holds against it -
     * the same arithmetic the obligation screen and the lifecycle's payment-first
     * rule use, so a row, its screen and its transitions cannot disagree.
     *
     * @param  array<int, string>  $appointmentIds
     * @return array<string, array{obligation_id: string|null, amount_due_minor: int|null, collected: bool}>
     */
    private function moneyFor(string $providerId, array $appointmentIds): array
    {
        if ($appointmentIds === []) {
            return [];
        }

        $obligations = DB::table('payment_obligations')
            ->where('provider_id', $providerId)
            ->whereIn('appointment_id', $appointmentIds)
            ->orderBy('created_at')
            ->get(['id', 'appointment_id', 'state', 'amount_minor']);

        $latest = [];

        foreach ($obligations as $obligation) {
            // Later rows win: a re-booked visit keeps its newest charge.
            $latest[(string) $obligation->appointment_id] = $obligation;
        }

        $net = [];

        if ($latest !== []) {
            $sums = DB::table('payment_transactions')
                ->whereIn('obligation_id', array_map(
                    static fn (object $obligation): string => (string) $obligation->id,
                    array_values($latest),
                ))
                ->selectRaw(
                    'obligation_id, sum(case when type = ? then amount_minor else -amount_minor end) as net',
                    [ObligationService::PAYMENT],
                )
                ->groupBy('obligation_id')
                ->pluck('net', 'obligation_id');

            foreach ($sums as $id => $value) {
                $net[(string) $id] = (int) $value;
            }
        }

        // The price each visit carries, for the ones with no account behind them: a
        // visit nobody billed still has a price, and saying what it costs is not the same
        // as saying it is owed.
        $prices = DB::table('appointments')
            ->whereIn('id', $appointmentIds)
            ->pluck('price_minor', 'id')
            ->toArray();

        $money = [];

        foreach ($appointmentIds as $appointmentId) {
            $obligation = $latest[$appointmentId] ?? null;
            $price = $prices[$appointmentId] ?? null;

            if ($obligation === null) {
                // Nobody billed this visit. A zero here read as "nothing left to pay",
                // which is a claim about money nobody ever asked for - the screen printed
                // «المتبقي 0» beside «لا حساب مسجل». Null says the amount is not known
                // because there is no charge, `billed` says no account exists, and the
                // price travels so the screen can show what the service costs.
                $money[$appointmentId] = [
                    'obligation_id' => null,
                    'amount_due_minor' => null,
                    'collected' => false,
                    'billed' => false,
                    'price_minor' => $price === null ? null : (int) $price,
                ];

                continue;
            }

            $id = (string) $obligation->id;
            // No amount yet: the visit exists and its price is settled at the desk. Null
            // travels as null so the screen can say «يُحدد لاحقاً» instead of a zero.
            $amount = $obligation->amount_minor === null ? null : (int) $obligation->amount_minor;
            $paid = $net[$id] ?? 0;
            $void = (string) $obligation->state === 'void';

            $money[$appointmentId] = [
                'obligation_id' => $id,
                'amount_due_minor' => $void ? 0 : ($amount === null ? null : max(0, $amount - $paid)),
                'collected' => $void || ($amount !== null && $paid >= $amount),
                'billed' => true,
                'price_minor' => $price === null ? null : (int) $price,
            ];
        }

        return $money;
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<string, array{obligation_id: string|null, amount_due_minor: int, collected: bool}>  $money
     * @param  array{doctor_profile_id: string|null}  $actor
     * @return array<string, mixed>
     */
    /**
     * The hours each branch keeps, read once per request.
     *
     * @var array<string, array<string, list<array{from: string, to: string}>|null>>
     */
    private array $openingWeeks = [];

    /**
     * The branch's own clock, read once per request.
     *
     * @var array<string, string>
     */
    private array $branchClocks = [];

    /**
     * Read the hours and the clock of every branch on this page in one query.
     *
     * Without this the marker below asks for the centre's week, the branch's week and
     * the branch's timezone once per branch, which is a query per branch on a page that
     * may hold several. The values are the same ones `OpeningHours::forBranch` would
     * read, so the answer does not change - only the price of asking.
     *
     * @param  array<int, object>  $rows
     */
    private function warmHours(array $rows, string $providerId): void
    {
        $ids = [];

        foreach ($rows as $row) {
            $branchId = (string) (((array) $row)['branch_id'] ?? '');

            if ($branchId !== '') {
                $ids[$branchId] = true;
            }
        }

        if ($ids === []) {
            return;
        }

        $columns = ['b.id', 'b.timezone', 'b.opening_hours'];

        // A deployment can reach production before the centre's week has a column
        // to live in. Reading it then throws, and a thrown query behind a list is
        // an empty screen with no message, so the join asks for what is there.
        if (OpeningHours::centreWeekExists()) {
            $columns[] = 'p.opening_hours as centre_hours';
        }

        $branches = DB::table('branches as b')
            ->join('providers as p', 'p.id', '=', 'b.provider_id')
            ->where('b.provider_id', $providerId)
            ->whereIn('b.id', array_keys($ids))
            ->get($columns);

        foreach ($branches as $branch) {
            $stored = (array) $branch;
            $id = (string) ($stored['id'] ?? '');

            $this->openingWeeks[$id] = OpeningHours::merge($stored['centre_hours'] ?? null, $stored['opening_hours'] ?? null);
            $this->branchClocks[$id] = (string) ($stored['timezone'] ?? 'Africa/Cairo');
        }
    }

    /**
     * Whether this visit now sits outside the clinic's hours.
     *
     * Hours can change after a booking exists, and the visit is not the clinic's to
     * cancel: the desk sees the marker and decides - keep it, or call the patient and
     * move it. A week with no hours written down never flags anything.
     *
     * @param  array<string, mixed>  $row
     */
    private function outsideHours(array $row): bool
    {
        $branchId = (string) ($row['branch_id'] ?? '');

        if ($branchId === '') {
            return false;
        }

        $week = $this->openingWeeks[$branchId] ??= OpeningHours::forBranch(
            (string) ($row['provider_id'] ?? ''),
            $branchId,
        );

        if ($week === []) {
            return false;
        }

        $timezone = $this->branchClocks[$branchId] ??= (string) (DB::table('branches')
            ->where('id', $branchId)
            ->value('timezone') ?? 'Africa/Cairo');

        $starts = CarbonImmutable::parse((string) $row['starts_at'], 'UTC')->setTimezone($timezone);
        $ends = CarbonImmutable::parse((string) $row['ends_at'], 'UTC')->setTimezone($timezone);

        return ! OpeningHours::allows($week, $starts, $ends);
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<string, mixed>  $money
     * @param  array<string, mixed>  $actor
     * @return array<string, mixed>
     */
    /**
     * The holder's name, asked once per person per request.
     *
     * The day list carries one row per visit and the same two or three people hold
     * them all, so the answer is kept rather than asked again for every row.
     */
    private function ownerName(mixed $ownerId): ?string
    {
        if ($ownerId === null || (string) $ownerId === '') {
            return null;
        }

        $id = (string) $ownerId;

        if (! array_key_exists($id, $this->ownerNames)) {
            $this->ownerNames[$id] = (string) DB::table('users')->where('id', $id)->value('name');
        }

        return $this->ownerNames[$id];
    }

    /**
     * When each of these visits reached a status, in one query.
     *
     * @param  array<int, string>  $appointmentIds
     * @return array<string, string>
     */
    private function momentsOf(string $providerId, array $appointmentIds, string $status): array
    {
        if ($appointmentIds === []) {
            return [];
        }

        $rows = DB::table('appointment_status_history')
            ->where('provider_id', $providerId)
            ->whereIn('appointment_id', $appointmentIds)
            ->where('to_status', $status)
            ->selectRaw('appointment_id, max(occurred_at) as moment')
            ->groupBy('appointment_id')
            ->pluck('moment', 'appointment_id')
            ->all();

        $moments = [];

        foreach ($rows as $id => $moment) {
            $moments[(string) $id] = (string) $moment;
        }

        return $moments;
    }

    /**
     * One visit, as a screen reads it.
     *
     * @param  array<string, mixed>  $row
     * @param  array<string, array<string, mixed>>  $money
     * @param  array<string, string|null>  $photoUrls
     * @param  array<string, mixed>  $actor
     * @return array<string, mixed>
     */
    private function present(
        array $row,
        ProviderAccess $access,
        string $providerId,
        array $money,
        array $photoUrls,
        array $actor,
        ?bool $canConfirm = null,
        ?string $viewerId = null,
        ?string $arrivedAt = null,
        ?string $beganAt = null,
    ): array {
        $visitMoney = $money[(string) $row['id']] ?? [
            'obligation_id' => null,
            'amount_due_minor' => null,
            'collected' => false,
            'billed' => false,
            'price_minor' => $row['price_minor'] === null ? null : (int) $row['price_minor'],
        ];

        return [
            'id' => (string) $row['id'],
            'patient_id' => (string) $row['patient_id'],
            // The face on the row the desk works from: drawn now and absolute, so the
            // console puts it straight into an image. The links were read for the whole
            // page in one query before this ran, so a row costs no statement of its own.
            // No picture answers null and the console draws the initials.
            'patient_photo_url' => $photoUrls[(string) $row['patient_id']] ?? null,
            'branch_id' => (string) $row['branch_id'],
            'doctor_profile_id' => (string) $row['doctor_profile_id'],
            'offering_id' => (string) $row['offering_id'],
            'status' => (string) $row['status'],
            // A visit past its end with nothing recorded is not upcoming any more, and it
            // is not history either: the desk still owes it an answer. Worked out from the
            // stored times, so the grid says so before any closer has run.
            'needs_outcome' => VisitOutcome::isMissing($row['status'] ?? null, $row['ends_at'] ?? null),
            // The confirmation call's own answer: booked until the call centre decides.
            'confirmation_state' => (string) ($row['confirmation_state'] ?? 'booked'),
            // How the booking arrived: the booker's post. A screen uses it to keep the
            // phone confirmation off a booking the desk took in person.
            'booking_channel' => (string) ($row['booking_channel'] ?? ''),
            // The clinic's hours can move under a booking that already exists. This is
            // the marker the desk and the call centre work from; it never blocks a read
            // and never cancels anything.
            'outside_hours' => $this->outsideHours($row),
            'confirmation_updated_at' => ($row['confirmation_updated_at'] ?? null) === null
                ? null
                : (string) $row['confirmation_updated_at'],
            // Who is calling this patient, and whether that is the person asking. A list
            // built for one employee hides the rows another one claimed.
            'confirmation_owner_user_id' => ($row['confirmation_owner_user_id'] ?? null) === null
                ? null
                : (string) $row['confirmation_owner_user_id'],
            'confirmation_claimed_by_me' => ($row['confirmation_owner_user_id'] ?? null) !== null
                && (string) $row['confirmation_owner_user_id'] === (string) $viewerId,
            // Who is holding the call, by name, so a screen can say «محمود، منذ 12 دقيقة»
            // without joining anything of its own.
            'confirmation_owner_name' => $this->ownerName($row['confirmation_owner_user_id'] ?? null),
            // Who recorded the confirmation itself - the person at the desk for an
            // in-person one, the caller for a phone one. Not the same question as who
            // holds the call, and the in-person state has no call to hold.
            'confirmation_updated_by_name' => $this->ownerName($row['confirmation_updated_by_user_id'] ?? null),
            // When the holder took it. The screen works out the age; the API does not
            // bake a duration into an answer that goes stale in a minute.
            'confirmation_claimed_at' => ($row['confirmation_owner_user_id'] ?? null) === null
                ? null
                : (($row['confirmation_updated_at'] ?? null) === null ? null : (string) $row['confirmation_updated_at']),
            'starts_at' => (string) $row['starts_at'],
            'ends_at' => (string) $row['ends_at'],
            // When the patient arrived, and when the doctor took them: the day list says
            // both on the row, and a visit whose hour has gone with neither is late.
            'checked_in_at' => $arrivedAt,
            'started_at' => $beganAt,
            'booking_mode' => (string) $row['booking_mode'],
            'booking_reference' => $row['booking_reference'] === null ? null : (string) $row['booking_reference'],
            // Display fields: Arabic-first, the same rule the catalogue follows.
            'patient_name' => $row['patient_name'] === null ? null : (string) $row['patient_name'],
            'patient_phone' => $row['patient_phone'] === null ? null : (string) $row['patient_phone'],
            'doctor_name' => $row['doctor_name'] === null ? null : (string) $row['doctor_name'],
            'branch_name' => $row['branch_name'] === null ? null : (string) $row['branch_name'],
            'branch_timezone' => $row['branch_timezone'] === null ? null : (string) $row['branch_timezone'],
            'country_code' => (string) $row['country_code'],
            'service_name' => $row['service_name_ar'] === null ? null : (string) $row['service_name_ar'],
            'service_name_ar' => $row['service_name_ar'] === null ? null : (string) $row['service_name_ar'],
            'service_name_en' => $row['service_name_en'] === null ? null : (string) $row['service_name_en'],
            'category_id' => ($row['category_id'] ?? null) === null ? null : (string) $row['category_id'],
            'category' => ($row['category_name'] ?? null) === null ? null : (string) $row['category_name'],
            'price_minor' => $row['price_minor'] === null ? null : (int) $row['price_minor'],
            'currency' => (string) $row['currency'],
            'duration_minutes' => (int) $row['duration_minutes'],
            // G-06: the visit does not start until this says the money is in.
            'payment_state' => $row['payment_state'] === null ? null : (string) $row['payment_state'],
            // What the desk can address on this row: the charge behind it and what is
            // still owed, so collect knows which obligation it is collecting on.
            'obligation_id' => $visitMoney['obligation_id'],
            // Null is "no amount to state", never "nothing left": `billed` says whether a
            // charge exists at all, and the price above says what the visit costs.
            'billed' => (bool) ($visitMoney['billed'] ?? false),
            'amount_due_minor' => $visitMoney['amount_due_minor'],
            // The client renders actions from this answer, never from a role name.
            'can' => VisitActions::forRow($row, $access, $providerId, $visitMoney, $actor, $canConfirm),
        ];
    }

    private function user(Request $request): User
    {
        /** @var User|null $user */
        $user = $request->user();

        abort_if($user === null, 401);

        return $user;
    }
}
