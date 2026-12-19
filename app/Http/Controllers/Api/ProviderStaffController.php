<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\RecordsAudit;
use App\Http\Controllers\Controller;
use App\Http\Requests\AddProviderMemberRequest;
use App\Http\Requests\UpdateProviderMemberRequest;
use App\Models\User;
use App\Services\ProviderStaff;
use App\Services\StaffRefused;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Who works at this provider, and with what role.
 *
 * Reaching any method means the caller is an active member (`provider.access`) and
 * an active supervisor (`provider.staff`). What remains is the pair of invariants
 * the service enforces: no self-granting, and no provider left without a
 * supervisor.
 */
final class ProviderStaffController extends Controller
{
    use RecordsAudit;

    public function __construct(private readonly ProviderStaff $staff) {}

    public function index(string $provider): JsonResponse
    {
        return response()->json(['data' => $this->staff->members($provider)]);
    }

    public function store(AddProviderMemberRequest $request, string $provider): JsonResponse
    {
        $actor = $this->user($request);

        return $this->attempt(function () use ($request, $provider, $actor): JsonResponse {
            $member = $this->staff->add($provider, $actor, $request->validated());

            $this->audit($request, $provider, 'member.added', 'provider_membership', $this->idOf($member), [], $member);

            return response()->json($member, 201);
        });
    }

    public function update(UpdateProviderMemberRequest $request, string $provider, string $membership): JsonResponse
    {
        $actor = $this->user($request);

        return $this->attempt(function () use ($request, $provider, $membership, $actor): JsonResponse {
            $before = $this->memberSnapshot($provider, $membership);

            $member = $this->staff->update($provider, $membership, $actor, $request->validated());

            $this->audit(
                $request,
                $provider,
                'member.updated',
                'provider_membership',
                $membership,
                $before,
                $this->memberSnapshot($provider, $membership),
            );

            return response()->json($member);
        });
    }

    public function suspend(Request $request, string $provider, string $membership): JsonResponse
    {
        $actor = $this->user($request);

        return $this->attempt(function () use ($request, $provider, $membership, $actor): JsonResponse {
            $before = $this->memberSnapshot($provider, $membership);

            $member = $this->staff->suspend($provider, $membership, $actor);

            $this->audit(
                $request,
                $provider,
                'member.suspended',
                'provider_membership',
                $membership,
                $before,
                $this->memberSnapshot($provider, $membership),
            );

            return response()->json($member);
        });
    }

    public function activate(Request $request, string $provider, string $membership): JsonResponse
    {
        $actor = $this->user($request);

        return $this->attempt(function () use ($request, $provider, $membership, $actor): JsonResponse {
            $before = $this->memberSnapshot($provider, $membership);

            $member = $this->staff->activate($provider, $membership, $actor);

            $this->audit(
                $request,
                $provider,
                'member.activated',
                'provider_membership',
                $membership,
                $before,
                $this->memberSnapshot($provider, $membership),
            );

            return response()->json($member);
        });
    }

    /**
     * Hands the member a temporary password and holds the account to the change screen.
     *
     * The plain password appears in this one response and nowhere else: it is not stored
     * and it is not in the audit line the service writes.
     */
    public function resetPassword(Request $request, string $provider, string $membership): JsonResponse
    {
        $actor = $this->user($request);

        return $this->attempt(function () use ($provider, $membership, $actor): JsonResponse {
            $result = $this->staff->resetPassword($provider, $membership, $actor);

            return response()->json([
                'data' => $result['member'],
                'temporary_password' => $result['temporary_password'],
            ]);
        });
    }

    /**
     * The membership and the grants that hang off it, as the audit entry keeps them.
     *
     * The roles and capabilities are the part of a membership that actually changes
     * access, so they are recorded with it.
     *
     * @return array<string, mixed>
     */
    private function memberSnapshot(string $providerId, string $membershipId): array
    {
        $membership = DB::table('provider_memberships')
            ->where('provider_id', $providerId)
            ->where('id', $membershipId)
            ->first(['user_id', 'status', 'starts_at', 'ends_at']);

        if ($membership === null) {
            return [];
        }

        /** @var array<string, mixed> $row */
        $row = (array) $membership;

        $row['roles'] = DB::table('provider_role_assignments')
            ->where('provider_id', $providerId)
            ->where('membership_id', $membershipId)
            ->where('status', 'active')
            ->whereNull('revoked_at')
            ->pluck('role')
            ->all();

        $row['capabilities'] = DB::table('provider_capability_assignments')
            ->where('provider_id', $providerId)
            ->where('membership_id', $membershipId)
            ->where('status', 'active')
            ->whereNull('revoked_at')
            ->pluck('capability')
            ->all();

        return $row;
    }

    /**
     * A string field from a service result, for use as an entity id.
     *
     * @param  array<string, mixed>  $row
     */
    private function idOf(array $row, string $key = 'id'): ?string
    {
        $value = $row[$key] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }

    private function user(Request $request): string
    {
        $user = $request->user();

        abort_unless($user instanceof User, 401);

        return $user->id;
    }

    private function attempt(callable $work): JsonResponse
    {
        try {
            return $work();
        } catch (StaffRefused $refused) {
            return response()->json(['reason' => $refused->reason], $refused->status);
        }
    }
}
