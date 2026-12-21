<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Booking\AppointmentLifecycle;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The doctor's own day, on the mobile app: their visits, and two decisions on them.
 *
 * The scope is the doctor's own profile, not the clinic: an appointment whose
 * doctor_profile_id is not this user's profile is never listed and cannot be moved,
 * whoever the caller is. The only actions here are arrival and no-show, and they take
 * the same AppointmentLifecycle the desk takes, so the state machine and the history
 * are the same ones. This route is not behind gate:G-06: it offers arrival and
 * no-show only, never the visit's start, so the payment transition it could not
 * complete is not something closing the desk's transitions should take away from
 * the doctor's own day.
 */
final class DoctorAppointmentController extends Controller
{
    /** The only two decisions a doctor makes here. */
    private const ACTIONS = ['check-in', 'no-show'];

    public function __construct(private readonly AppointmentLifecycle $lifecycle) {}

    public function index(Request $request): JsonResponse
    {
        $profileId = $this->profileId($request);

        $from = $request->query('from');
        $to = $request->query('to');
        $status = $request->query('status');

        $rows = DB::table('appointments as a')
            ->leftJoin('patients as pt', 'pt.id', '=', 'a.patient_id')
            ->leftJoin('users as pu', 'pu.id', '=', 'pt.user_id')
            ->leftJoin('branches as b', 'b.id', '=', 'a.branch_id')
            ->leftJoin('doctor_service_branches as o', 'o.id', '=', 'a.offering_id')
            ->leftJoin('provider_services as s', 's.id', '=', 'o.provider_service_id')
            ->leftJoin('service_categories as c', 'c.id', '=', 's.category_id')
            ->where('a.doctor_profile_id', $profileId)
            ->when(is_string($from) && $from !== '', static fn (Builder $query): Builder => $query->where('a.starts_at', '>=', $from.' 00:00:00'))
            ->when(is_string($to) && $to !== '', static fn (Builder $query): Builder => $query->where('a.starts_at', '<=', $to.' 23:59:59'))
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
