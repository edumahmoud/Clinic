<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Where the caller works: the provider memberships that are theirs, with the roles
 * and capabilities each one currently carries.
 *
 * The web needs this to send a signed-in person to the right place: a patient has no
 * membership, a doctor has one with the doctor role, the reception desk has one with
 * the booking employee role. It answers only for the caller's own user id, and a
 * suspended or revoked membership is listed with its status but carries no grants,
 * because ProviderAccess would refuse every call it makes anyway.
 */
final class MeMembershipController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $memberships = DB::table('provider_memberships as m')
            ->join('providers as p', 'p.id', '=', 'm.provider_id')
            ->where('m.user_id', (string) $user->id)
            ->orderBy('p.display_name')
            ->get([
                'm.id',
                'm.provider_id',
                'm.status',
                'p.display_name as provider_name',
                'p.status as provider_status',
            ]);

        if ($memberships->isEmpty()) {
            return response()->json(['data' => []]);
        }

        // A grant only counts while its membership is active: the same rule
        // ProviderAccess applies, so this list can never promise more than the API
        // will allow. A suspended membership still appears, with its status.
        $activeMembershipIds = $memberships
            ->filter(static fn (object $membership): bool => (string) $membership->status === 'active')
            ->pluck('id')
            ->all();

        $roles = $this->effectiveGrants('provider_role_assignments', 'role', $activeMembershipIds);
        $capabilities = $this->effectiveGrants('provider_capability_assignments', 'capability', $activeMembershipIds);

        $branchIds = $roles->pluck('branch_id')
            ->merge($capabilities->pluck('branch_id'))
            ->filter()
            ->unique()
            ->values()
            ->all();

        $branchNames = $branchIds === []
            ? []
            : DB::table('branches')->whereIn('id', $branchIds)->pluck('name', 'id')->all();

        $data = [];

        foreach ($memberships as $membership) {
            $id = (string) $membership->id;

            $scopes = $roles->where('membership_id', $id)->pluck('branch_id')
                ->merge($capabilities->where('membership_id', $id)->pluck('branch_id'))
                ->unique()
                ->values()
                ->all();

            // A member with no grant at all still appears, so the client can say why
            // there is nothing to open rather than showing an empty list.
            if ($scopes === []) {
                $scopes = [null];
            }

            foreach ($scopes as $branchId) {
                $branchId = $branchId === null ? null : (string) $branchId;

                $data[] = [
                    'provider_id' => (string) $membership->provider_id,
                    'provider_name' => (string) $membership->provider_name,
                    'provider_status' => (string) $membership->provider_status,
                    'membership_id' => $id,
                    'membership_status' => (string) $membership->status,
                    'branch_id' => $branchId,
                    'branch_name' => $branchId === null ? null : ($branchNames[$branchId] ?? null),
                    'provider_wide' => $branchId === null,
                    'roles' => $this->values($roles, $id, $branchId, 'role'),
                    'capabilities' => $this->values($capabilities, $id, $branchId, 'capability'),
                ];
            }
        }

        return response()->json(['data' => $data]);
    }

    /**
     * @param  array<int, string>  $membershipIds
     * @return Collection<int, object>
     */
    private function effectiveGrants(string $table, string $column, array $membershipIds): Collection
    {
        if ($membershipIds === []) {
            return collect();
        }

        $now = now();

        return DB::table($table)
            ->whereIn('membership_id', $membershipIds)
            ->where('status', 'active')
            ->whereNull('revoked_at')
            ->where(function (Builder $query) use ($now): void {
                $query->whereNull('starts_at')->orWhere('starts_at', '<=', $now);
            })
            ->where(function (Builder $query) use ($now): void {
                $query->whereNull('ends_at')->orWhere('ends_at', '>', $now);
            })
            ->get(['membership_id', 'branch_id', $column]);
    }

    /**
     * @param  Collection<int, object>  $grants
     * @return array<int, string>
     */
    private function values(Collection $grants, string $membershipId, ?string $branchId, string $column): array
    {
        return $grants
            ->where('membership_id', $membershipId)
            ->filter(static fn (object $grant): bool => ($grant->branch_id === null ? null : (string) $grant->branch_id) === $branchId)
            ->pluck($column)
            ->unique()
            ->sort()
            ->values()
            ->all();
    }
}
