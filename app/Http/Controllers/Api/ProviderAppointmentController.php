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

        $user = $this->user($request);
        $access = new ProviderAccess((string) $user->id);

        // A member whose `operations` grant is branch-scoped reads one branch at a
        // time: without a branch the list would show branches they cannot work in.
        $providerWide = $access->hasRole($provider, 'provider_supervisor')
            || $access->hasCapability($provider, 'operations');

        if (! $providerWide && (! is_string($branch) || $branch === '')) {
            return response()->json(['reason' => 'branch_scope_required'], 403);
        }

        $page = DB::table('appointments')
            ->where('provider_id', $provider)
            ->when(is_string($status) && $status !== '', static fn (Builder $query): Builder => $query->where('status', $status))
            ->when(is_string($doctor) && $doctor !== '', static fn (Builder $query): Builder => $query->where('doctor_profile_id', $doctor))
            ->when(is_string($branch) && $branch !== '', static fn (Builder $query): Builder => $query->where('branch_id', $branch))
            ->when(is_string($from) && $from !== '', static fn (Builder $query): Builder => $query->where('starts_at', '>=', $from.' 00:00:00'))
            ->when(is_string($to) && $to !== '', static fn (Builder $query): Builder => $query->where('starts_at', '<=', $to.' 23:59:59'))
            ->orderBy('starts_at')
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

    public function transition(AppointmentTransitionRequest $request, string $provider, string $appointment, string $action): JsonResponse
    {
        $user = $this->user($request);

        $exists = DB::table('appointments')
            ->where('provider_id', $provider)
            ->where('id', $appointment)
            ->exists();

        if (! $exists) {
            throw new NotFoundHttpException('Appointment not found.');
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
    private function present(array $row): array
    {
        return [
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
