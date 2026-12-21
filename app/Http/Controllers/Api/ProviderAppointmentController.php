<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Authorization\ProviderAccess;
use App\Booking\AppointmentHistory;
use App\Booking\AppointmentLifecycle;
use App\Booking\BookingResult;
use App\Http\Controllers\Controller;
use App\Http\Requests\AppointmentTransitionRequest;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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
    public function __construct(private readonly AppointmentLifecycle $lifecycle) {}

    public function index(Request $request, string $provider): JsonResponse
    {
        $perPage = min(100, max(1, (int) $request->query('per_page', '25')));
        $status = $request->query('status');
        $doctor = $request->query('doctor');
        $from = $request->query('from');
        $to = $request->query('to');
        $branch = $request->query('branch_id');
        $search = $request->query('q');

        $user = $this->user($request);
        $access = new ProviderAccess((string) $user->id);

        // A doctor reads their own visits, and only their own: the list is the clinic's,
        // and being on the clinic's staff does not make a doctor the clinic. A supervisor
        // keeps the whole provider. Anyone else who is a doctor here is scoped to their
        // own profile whatever the client asked for, and naming another doctor is refused
        // rather than quietly ignored - a filter that answers a different question than
        // the one it was asked is how a doctor ends up reading another doctor's patients.
        $ownProfile = DB::table('doctor_profiles as dp')
            ->join('doctor_affiliations as aff', 'aff.doctor_profile_id', '=', 'dp.id')
            ->where('aff.provider_id', $provider)
            ->where('aff.status', 'active')
            ->where('dp.user_id', (string) $user->id)
            ->value('dp.id');

        $isSupervisor = $access->hasRole($provider, 'provider_supervisor');
        $scopedToSelf = $ownProfile !== null && ! $isSupervisor;

        if ($scopedToSelf) {
            if (is_string($doctor) && $doctor !== '' && $doctor !== (string) $ownProfile) {
                return response()->json(['reason' => 'doctor_scope_forbidden'], 403);
            }

            $doctor = (string) $ownProfile;
        }

        // A member whose `operations` grant is branch-scoped reads one branch at a
        // time: without a branch the list would show branches they cannot work in.
        // The payload carries the branch, so the question is about that branch: a
        // provider-wide member may ask for any of them, and a branch-scoped one only for
        // the branch the grant names. Naming no branch stays the provider-wide read.
        // A doctor reading their own visits has already been narrowed to themselves, so
        // the operations grant the desk holds is not asked of them.
        if (is_string($branch) && $branch !== '') {
            if (! $access->mayActOnBranch($provider, 'operations', $branch)) {
                return response()->json(['reason' => 'branch_scope_forbidden'], 403);
            }
        } elseif (! $scopedToSelf
            && ! $isSupervisor
            && ! $access->hasCapability($provider, 'operations')) {
            return response()->json(['reason' => 'branch_scope_required'], 403);
        }

        // The list is what the front desk works from, so it carries the names behind
        // the identifiers: a row of UUIDs cannot be read at a counter. The joins are
        // left joins on the same provider's own rows; the money columns are not read
        // here, so this cannot disagree with the ledger.
        $page = DB::table('appointments as a')
            ->leftJoin('patients as pt', 'pt.id', '=', 'a.patient_id')
            ->leftJoin('users as pu', 'pu.id', '=', 'pt.user_id')
            ->leftJoin('doctor_profiles as dp', 'dp.id', '=', 'a.doctor_profile_id')
            ->leftJoin('users as du', 'du.id', '=', 'dp.user_id')
            ->leftJoin('branches as b', 'b.id', '=', 'a.branch_id')
            ->leftJoin('doctor_service_branches as o', 'o.id', '=', 'a.offering_id')
            ->leftJoin('provider_services as s', 's.id', '=', 'o.provider_service_id')
            ->leftJoin('service_categories as c', 'c.id', '=', 's.category_id')
            ->where('a.provider_id', $provider)
            ->when(is_string($status) && $status !== '', static fn (Builder $query): Builder => $query->where('a.status', $status))
            ->when(is_string($doctor) && $doctor !== '', static fn (Builder $query): Builder => $query->where('a.doctor_profile_id', $doctor))
            ->when(is_string($branch) && $branch !== '', static fn (Builder $query): Builder => $query->where('a.branch_id', $branch))
            ->when(is_string($from) && $from !== '', static fn (Builder $query): Builder => $query->where('a.starts_at', '>=', $from.' 00:00:00'))
            ->when(is_string($to) && $to !== '', static fn (Builder $query): Builder => $query->where('a.starts_at', '<=', $to.' 23:59:59'))
            // A counter search: the patient's name, or the booking reference they
            // read out. Wildcards in the term are escaped so a name cannot widen it.
            ->when(is_string($search) && trim($search) !== '', function (Builder $query) use ($search): void {
                $term = '%'.addcslashes(trim($search), '\\%_').'%';
                $query->where(function (Builder $inner) use ($term): void {
                    $inner->where('pt.display_name', 'like', $term)
                        ->orWhere('a.booking_reference', 'like', $term);
                });
            })
            ->orderBy('a.starts_at')
            ->select([
                'a.*',
                'pt.display_name as patient_name',
                DB::raw('COALESCE(pt.phone, pu.phone) as patient_phone'),
                'du.name as doctor_name',
                'b.name as branch_name',
                's.name_ar as service_name_ar',
                's.name_en as service_name_en',
                // «جاي ليه»: the service, the category it sits in, and the price the
                // visit was booked at - the price on the row, not today's catalogue.
                's.category_id as category_id',
                'c.name as category_name',
                // What is owed on the visit, for the desk that collects before the
                // doctor starts: one subquery, so a row never multiplies.
                DB::raw('(select po.state from payment_obligations po where po.appointment_id = a.id order by po.created_at desc limit 1) as payment_state'),
            ])
            ->paginate($perPage);

        return response()->json([
            'data' => array_map(fn (object $row): array => $this->present((array) $row, $scopedToSelf), $page->items()),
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

        $branchId = DB::table('appointments')
            ->where('provider_id', $provider)
            ->where('id', $appointment)
            ->value('branch_id');

        if ($branchId === null && ! DB::table('appointments')->where('provider_id', $provider)->where('id', $appointment)->exists()) {
            throw new NotFoundHttpException(__('errors.not_found.appointment'));
        }

        // The branch that matters is the appointment's, not the one the client named.
        abort_unless(
            (new ProviderAccess((string) $user->id))->mayActOnBranch($provider, 'operations', $branchId === null ? null : (string) $branchId),
            403,
            'branch_scope_forbidden',
        );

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
     * One row of the list.
     *
     * `$forTheVisitsDoctor` adds the two flags only a doctor acts on: whether the visit can
     * be confirmed again, and whether it is ready to start (checked in, money in - G-06,
     * collection first). The desk's row keeps exactly the shape it had.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function present(array $row, bool $forTheVisitsDoctor = false): array
    {
        $presented = [
            'id' => (string) $row['id'],
            'patient_id' => (string) $row['patient_id'],
            'branch_id' => (string) $row['branch_id'],
            'doctor_profile_id' => (string) $row['doctor_profile_id'],
            'offering_id' => (string) $row['offering_id'],
            'status' => (string) $row['status'],
            'starts_at' => (string) $row['starts_at'],
            'ends_at' => (string) $row['ends_at'],
            'booking_mode' => (string) $row['booking_mode'],
            'booking_reference' => $row['booking_reference'] === null ? null : (string) $row['booking_reference'],
            // Display fields: Arabic-first, the same rule the catalogue follows.
            'patient_name' => $row['patient_name'] === null ? null : (string) $row['patient_name'],
            'patient_phone' => $row['patient_phone'] === null ? null : (string) $row['patient_phone'],
            'doctor_name' => $row['doctor_name'] === null ? null : (string) $row['doctor_name'],
            'branch_name' => $row['branch_name'] === null ? null : (string) $row['branch_name'],
            'service_name' => $row['service_name_ar'] === null ? null : (string) $row['service_name_ar'],
            'service_name_ar' => $row['service_name_ar'] === null ? null : (string) $row['service_name_ar'],
            'service_name_en' => $row['service_name_en'] === null ? null : (string) $row['service_name_en'],
            'category_id' => ($row['category_id'] ?? null) === null ? null : (string) $row['category_id'],
            'category' => ($row['category_name'] ?? null) === null ? null : (string) $row['category_name'],
            'price_minor' => (int) $row['price_minor'],
            'currency' => (string) $row['currency'],
            'duration_minutes' => (int) $row['duration_minutes'],
            // G-06: the visit does not start until this says the money is in.
            'payment_state' => $row['payment_state'] === null ? null : (string) $row['payment_state'],
        ];

        if (! $forTheVisitsDoctor) {
            return $presented;
        }

        $status = (string) $row['status'];
        $paymentState = $row['payment_state'] === null ? null : (string) $row['payment_state'];

        $presented['can_confirm'] = $status === 'confirmed';
        $presented['ready_to_start'] = $status === 'checked_in'
            && ($paymentState === null || in_array($paymentState, ['paid', 'void'], true));

        return $presented;
    }

    private function user(Request $request): User
    {
        /** @var User|null $user */
        $user = $request->user();

        abort_if($user === null, 401);

        return $user;
    }
}
