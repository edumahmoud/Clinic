<?php

declare(strict_types=1);

namespace App\Authorization;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Resolves what a user may do inside a provider.
 *
 * The database is the source of truth: an open provider, an active membership, an
 * active grant whose effective window covers the requested moment, and a branch
 * scope that is either provider-wide (NULL) or exactly the requested branch.
 * Expired, revoked and suspended grants never resolve, and a grant made in one
 * provider can never be reached through another provider's identifier.
 *
 * A suspended or closed provider holds no access at all, however fresh the
 * membership is: the tenant is the outermost check, not the innermost.
 */
final class ProviderAccess
{
    /** Provider states that deny every member, whatever their grants say. */
    private const BLOCKED_PROVIDER_STATUSES = ['suspended', 'closed'];

    private readonly AccessCache $cache;

    public function __construct(private readonly string $userId)
    {
        $this->cache = AccessCache::for(request());
    }

    /**
     * @return array{roles: array<int, string>, capabilities: array<int, string>}
     */
    public function grantsFor(string $providerId, ?string $branchId = null): array
    {
        $key = $this->userId.'|'.$providerId.'|'.($branchId ?? '');

        if (isset($this->cache->grants[$key])) {
            return $this->cache->grants[$key];
        }

        if ($this->hasActiveMembership($providerId) === false) {
            return $this->cache->grants[$key] = ['roles' => [], 'capabilities' => []];
        }

        return $this->cache->grants[$key] = [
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

    /**
     * Whether the capability is granted anywhere in the provider, on any branch.
     *
     * Used to tell a member who must name a branch from a member who has no grant at
     * all, so the refusal says which of the two it is.
     */
    public function hasCapabilityOnAnyBranch(string $providerId, string $capability): bool
    {
        if ($this->hasActiveMembership($providerId) === false) {
            return false;
        }

        return $this->effectiveQuery('provider_capability_assignments', $providerId)
            ->where('capability', $capability)
            ->whereIn('membership_id', function ($sub) use ($providerId): void {
                $sub->select('id')
                    ->from('provider_memberships')
                    ->where('provider_id', $providerId)
                    ->where('user_id', $this->userId)
                    ->where('status', 'active');
            })
            ->exists();
    }

    /**
     * Whether this member's grants at the centre are held provider-wide.
     *
     * The memberships answer the console reads says `provider_wide` when every role and
     * capability row of the membership names no branch. A read that then refuses the
     * same member for want of a branch contradicts the answer this API already gave, so
     * the refusal asks this first: only a member genuinely scoped to one branch has to
     * name it.
     */
    public function isProviderWide(string $providerId): bool
    {
        if ($this->hasActiveMembership($providerId) === false) {
            return false;
        }

        $scoped = $this->effectiveQuery('provider_role_assignments', $providerId)
            ->whereIn('membership_id', function ($sub) use ($providerId): void {
                $sub->select('id')
                    ->from('provider_memberships')
                    ->where('provider_id', $providerId)
                    ->where('user_id', $this->userId)
                    ->where('status', 'active');
            })
            ->whereNotNull('branch_id')
            ->exists()
            || $this->effectiveQuery('provider_capability_assignments', $providerId)
                ->whereIn('membership_id', function ($sub) use ($providerId): void {
                    $sub->select('id')
                        ->from('provider_memberships')
                        ->where('provider_id', $providerId)
                        ->where('user_id', $this->userId)
                        ->where('status', 'active');
                })
                ->whereNotNull('branch_id')
                ->exists();

        return $scoped === false;
    }

    /**
     * Whether this user may act on a resource that lives in one branch.
     *
     * The branch comes from the resource, never from the request: a grant made for branch
     * A must not authorise a check-in, a payment or a pass on an appointment in branch B,
     * however the client fills in its own query string. A supervisor is provider-wide by
     * role, and a grant with no branch is provider-wide by definition.
     */
    public function mayActOnBranch(string $providerId, string $capability, ?string $branchId): bool
    {
        if ($this->hasRole($providerId, 'provider_supervisor')) {
            return true;
        }

        return $this->hasCapability($providerId, $capability, $branchId);
    }

    /**
     * A role that reads the centre and never writes it.
     *
     * The accountant opens the money — the ledger, the reports, the receipts — and is
     * refused every action that moves it. Naming the role here keeps that rule in one
     * place instead of in each screen that happens to have a button.
     */
    public function isReadOnly(string $providerId): bool
    {
        if ($this->hasRole($providerId, 'provider_supervisor')) {
            return false;
        }

        return $this->hasRole($providerId, 'accountant');
    }

    public function isMember(string $providerId): bool
    {
        return $this->hasActiveMembership($providerId);
    }

    /**
     * The provider row itself, read live: `null` when there is no such provider.
     */
    public function providerStatus(string $providerId): ?string
    {
        if (array_key_exists($providerId, $this->cache->providerStatus)) {
            return $this->cache->providerStatus[$providerId];
        }

        $status = DB::table('providers')->where('id', $providerId)->value('status');

        return $this->cache->providerStatus[$providerId] = $status === null ? null : (string) $status;
    }

    /**
     * A provider that is suspended or closed denies every member, immediately.
     *
     * A `pending` provider is not blocked: its own staff still configure it before
     * the platform opens it, and public booking is a separate check that requires
     * `active` (see BookingService).
     */
    public function providerIsBlocked(string $providerId): bool
    {
        return in_array($this->providerStatus($providerId), self::BLOCKED_PROVIDER_STATUSES, true);
    }

    private function hasActiveMembership(string $providerId): bool
    {
        $key = $this->userId.'|'.$providerId;

        if (isset($this->cache->memberships[$key])) {
            return $this->cache->memberships[$key];
        }

        if ($this->providerIsBlocked($providerId)) {
            return $this->cache->memberships[$key] = false;
        }

        return $this->cache->memberships[$key] = $this->effectiveQuery('provider_memberships', $providerId)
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
