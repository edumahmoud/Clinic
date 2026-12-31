<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Booking\AppointmentLifecycle;
use App\Booking\AppointmentTransitions;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\DayBounds;
use App\Support\FeatureGate;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The doctor's own day: their visits, and the decisions that are theirs on them.
 *
 * The scope is the doctor's own profile, not the clinic: an appointment whose
 * doctor_profile_id is not this user's profile is never listed and cannot be moved,
 * whoever the caller is. Arrival, no-show, start and complete all take the same
 * AppointmentLifecycle the desk takes, so the state machine, the payment-first rule
 * and the history are the same ones - the doctor simply reaches them on their own
 * visit instead of through the desk. Arrival and no-show stay ungated; starting and
 * completing keep the G-06 gate the desk's transition route carries.
 */
final class DoctorAppointmentController extends Controller
{
    /** The four decisions a doctor makes on their own visit. */
    private const ACTIONS = ['check-in', 'no-show', 'start', 'complete'];

    public function __construct(private readonly AppointmentLifecycle $lifecycle) {}

    public function index(Request $request): JsonResponse
    {
        $profileId = $this->profileId($request);

        $from = $request->query('from');
        $to = $request->query('to');
        $status = $request->query('status');
        // The centre this doctor works in, so their day is read on the centre's clock:
        // a profile carries no provider of its own, the offering it works under does.
        $providerId = (string) DB::table('doctor_service_branches')
            ->where('doctor_profile_id', $profileId)
            ->value('provider_id');
        $bounds = DayBounds::range($providerId, is_string($from) ? $from : null, is_string($to) ? $to : null);

        $rows = DB::table('appointments as a')
            ->leftJoin('patients as pt', 'pt.id', '=', 'a.patient_id')
            ->leftJoin('users as pu', 'pu.id', '=', 'pt.user_id')
            ->leftJoin('branches as b', 'b.id', '=', 'a.branch_id')
            ->leftJoin('doctor_service_branches as o', 'o.id', '=', 'a.offering_id')
            ->leftJoin('provider_services as s', 's.id', '=', 'o.provider_service_id')
            ->leftJoin('service_categories as c', 'c.id', '=', 's.category_id')
            ->where('a.doctor_profile_id', $profileId)
            ->when($bounds !== null, static fn (Builder $query): Builder => $query->where('a.starts_at', '>=', $bounds[0]))
            ->when($bounds !== null && $to !== null, static fn (Builder $query): Builder => $query->where('a.starts_at', '<=', $bounds[1]))
            ->when(is_string($status) && $status !== '', static fn (Builder $query): Builder => $query->where('a.status', $status))
            ->orderBy('a.starts_at')
            ->get([
                'a.id',
                'a.booking_reference',
                'a.starts_at',
                'a.ends_at',
                'a.status',
                'a.provider_id',
                'a.branch_id',
                'pt.display_name as patient_name',
                'pu.name as patient_user_name',
                'b.name as branch_name',
                's.name_ar as service_name',
                's.name_en as service_name_en',
                'c.name as category_name',
                'a.price_minor',
                'a.currency',
                // The money side of the same visit, read the way the desk reads it:
                // one subquery per row, so an appointment with no obligation (or one
                // whose charge was voided) still appears once.
                DB::raw('(select po.state from payment_obligations po where po.appointment_id = a.id order by po.created_at desc limit 1) as payment_state'),
            ]);

        $data = $rows->map(static function (object $row): array {
            $status = (string) $row->status;
            $paymentState = $row->payment_state === null ? null : (string) $row->payment_state;
            // G-06, collection first: a checked-in visit whose money is not in is not
            // ready to start, and the doctor's screen says so instead of offering a
            // start the transition would refuse.
            $collected = $paymentState === null || in_array($paymentState, ['paid', 'void'], true);

            return [
                'id' => (string) $row->id,
                'booking_reference' => (string) $row->booking_reference,
                'starts_at' => (string) $row->starts_at,
                'ends_at' => (string) $row->ends_at,
                'status' => $status,
                'patient_name' => $row->patient_name ?? $row->patient_user_name,
                'service_name' => $row->service_name ?? $row->service_name_en,
                'category' => $row->category_name,
                'price_minor' => (int) $row->price_minor,
                'currency' => (string) $row->currency,
                'branch_name' => $row->branch_name,
                'can_confirm' => in_array($status, ['confirmed'], true),
                'payment_state' => $paymentState,
                'ready_to_start' => $status === 'checked_in' && $collected,
                // What this doctor may do to this visit, decided here: the row is
                // already theirs, so the state machine and the payment-first rule are
                // the only questions left.
                'can' => [
                    'check_in' => AppointmentTransitions::target('check-in', $status) !== null,
                    'no_show' => AppointmentTransitions::target('no-show', $status) !== null
                        && self::pastGrace((string) $row->starts_at),
                    'start' => FeatureGate::enabled('G-06')
                        && $collected
                        && AppointmentTransitions::target('start', $status) !== null,
                    'complete' => FeatureGate::enabled('G-06')
                        && AppointmentTransitions::target('complete', $status) !== null,
                ],
            ];
        })->all();

        return response()->json([
            'data' => $data,
            'meta' => [
                'from' => $from,
                'to' => $to,
                'status' => $status,
                'count' => count($data),
            ],
        ]);
    }

    public function confirm(Request $request, string $appointment): JsonResponse
    {
        $profileId = $this->profileId($request);

        $data = $request->validate([
            'action' => ['required', 'string', 'in:'.implode(',', self::ACTIONS)],
        ]);

        $action = (string) $data['action'];

        $row = DB::table('appointments')->where('id', $appointment)->first();

        if ($row === null) {
            return response()->json(['reason' => 'appointment_not_found'], 404);
        }

        // Somebody else's visit is not this doctor's to move, and it is not described
        // beyond that: the answer is a plain refusal.
        if ((string) $row->doctor_profile_id !== $profileId) {
            abort(403);
        }

        // Arrival is the desk's, not the doctor's: a doctor who arrives their own
        // patient writes the same fact the door writes, and the centre's rule is that
        // the door does it. The doctor starts a visit the desk has already arrived and
        // the desk has already collected for.
        if ($action === 'check-in') {
            return response()->json([
                'reason' => 'check_in_at_the_desk',
                'message' => 'تسجيل الحضور في الاستقبال. الطبيب بيبدأ الزيارة بعد الحضور والتحصيل.',
            ], 409);
        }

        // No-show and the two that move the visit keep the launch gate the desk's
        // transition route carries. Starting and completing are the visit's own.
        if (in_array($action, ['start', 'complete'], true)) {
            abort_unless(FeatureGate::enabled('G-06'), 503, FeatureGate::message('G-06'));
        }

        /** @var User $user */
        $user = $request->user();

        $result = $this->lifecycle->transition(
            (string) $row->provider_id,
            $appointment,
            $action,
            (string) $user->id,
            'doctor',
        );

        if (! $result->isSuccess()) {
            return response()->json([
                'reason' => $result->reason ?? 'transition_not_allowed',
                'appointment_id' => $appointment,
            ], 409);
        }

        $fresh = DB::table('appointments')->where('id', $appointment)->first();

        return response()->json([
            'appointment' => [
                'id' => $appointment,
                'status' => (string) $fresh->status,
                'action' => $action,
            ],
        ]);
    }

    /** The same grace the lifecycle applies before a visit can be called a no-show. */
    private static function pastGrace(string $startsAt): bool
    {
        $grace = (int) config('scheduling.no_show_grace_minutes', 0);

        return now()->gte(CarbonImmutable::parse($startsAt, 'UTC')->addMinutes($grace));
    }

    /** The signed-in user's doctor profile, or a refusal: this app is for doctors. */
    private function profileId(Request $request): string
    {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(401);
        }

        $profileId = DB::table('doctor_profiles')->where('user_id', (string) $user->id)->value('id');

        if (! is_string($profileId)) {
            abort(403, 'doctor_profile_not_found');
        }

        return $profileId;
    }
}
