<?php

declare(strict_types=1);

namespace App\Authorization;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Resolves what a user may do inside a provider.
 *
 * The database is the source of truth: an active membership, an active grant
 * whose effective window covers the requested moment, and a branch scope that is
 * either provider-wide (NULL) or exactly the requested branch. Expired, revoked
 * and suspended grants never resolve, and a grant made in one provider can never
 * be reached through another provider's identifier.
 */
final class ProviderAccess
{
    public function __construct(private readonly string $userId)
    {
    }

    /**
     * @return array{roles: array<int, string>, capabilities: array<int, string>}
     */
    public function grantsFor(string $providerId, ?string $branchId = null): array
    {
        if ($this->hasActiveMembership($providerId) === false) {
            return ['roles' => [], 'capabilities' => []];
        }

        return [
            'roles' => $this->activeGrants($providerId, 'provider_role_assignments', 'role', $branchId),
            'capabilities' => $this->activeGrants($providerId, 'provider_capability_assignments', 'capability', $branchId),
        ];
    }

    public function hasRole(string $providerId, string $role, ?string $branchId = null): bool
    {
        return in_array($role, $this->grantsFor($providerId, $branchId)['roles'], true);
    }

    public function hasCapability(string $providerId, string $capability, ?string $branchId = null): bool
    {
        return in_array($capability, $this->grantsFor($providerId, $branchId)['capabilities'], true);
    }

    public function isMember(string $providerId): bool
    {
        return $this->hasActiveMembership($providerId);
    }

    private function hasActiveMembership(string $providerId): bool
    {
        return $this->effectiveQuery('provider_memberships', $providerId)
            ->where('user_id', $this->userId)
            ->exists();
    }

    /**
     * @return array<int, string>
     */
    private function activeGrants(string $providerId, string $table, string $column, ?string $branchId): array
    {
        $query = $this->effectiveQuery($table, $providerId)
            ->whereIn('membership_id', function ($sub) use ($providerId): void {
                $sub->select('id')
                    ->from('provider_memberships')
                    ->where('provider_id', $providerId)
                    ->where('user_id', $this->userId)
                    ->where('status', 'active');
            })
            ->where(function (Builder $scope) use ($branchId): void {
                $scope->whereNull('branch_id');

                if ($branchId !== null && Str::isUuid($branchId)) {
                    $scope->orWhere('branch_id', $branchId);
                }
            });

        return $query->pluck($column)->all();
    }

    private function effectiveQuery(string $table, string $providerId): Builder
    {
        $now = now();

        return DB::table($table)
            ->where('provider_id', $providerId)
            ->where('status', 'active')
            ->where(function (Builder $query) use ($now): void {
                $query->whereNull('starts_at')->orWhere('starts_at', '<=', $now);
            })
            ->where(function (Builder $query) use ($now): void {
                $query->whereNull('ends_at')->orWhere('ends_at', '>', $now);
            })
            ->when(
                $table !== 'provider_memberships',
                fn (Builder $query) => $query->whereNull('revoked_at')
            );
    }
}
