<?php

declare(strict_types=1);

namespace App\Membership;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Where a signed-in person works: their memberships, and the grants each one carries.
 *
 * The API and the web both read this, so a screen can only ever offer what the same
 * rules will allow: a grant counts only while its membership is active, its own status
 * is active, it was not revoked, and its window covers now. A suspended membership is
 * still listed, with its status, so a person sees why there is nothing to open.
 */
final class Workspace
{
    /** @var array<string, array<int, array<string, mixed>>> */
    private array $answered = [];

    /**
     * @return array<int, array<string, mixed>>
     */
    public function forUser(string $userId): array
    {
        if (isset($this->answered[$userId])) {
            return $this->answered[$userId];
        }

        $memberships = DB::table('provider_memberships as m')
            ->join('providers as p', 'p.id', '=', 'm.provider_id')
            // The doctor's own profile, when this member is one: starting and finishing a
            // visit are the visit's own doctor's acts, and the console can only know which
            // doctor this person is if the membership says so. A member with no profile
            // answers null, and the console treats them as not that doctor.
            ->leftJoin('doctor_profiles as d', 'd.user_id', '=', 'm.user_id')
            ->where('m.user_id', $userId)
            ->orderBy('p.display_name')
            ->get([
                'm.id',
                'm.provider_id',
                'm.status',
                'd.id as doctor_profile_id',
                // The post is the member's own label for their job, and the person is the
                // only one who sees it here: without it a call-centre session falls back to
                // the role and the header names the wrong desk.
                'm.post',
                'm.job_title',
                'p.display_name as provider_name',
                'p.status as provider_status',
            ]);

        if ($memberships->isEmpty()) {
            return $this->answered[$userId] = [];
        }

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
                    'doctor_profile_id' => $membership->doctor_profile_id === null
                        ? null
                        : (string) $membership->doctor_profile_id,
                    'post' => $membership->post === null ? null : (string) $membership->post,
                    'job_title' => $membership->job_title === null ? null : (string) $membership->job_title,
                    'branch_id' => $branchId,
                    'branch_name' => $branchId === null ? null : ($branchNames[$branchId] ?? null),
                    'provider_wide' => $branchId === null,
                    'roles' => $this->values($roles, $id, $branchId, 'role'),
                    'capabilities' => $this->values($capabilities, $id, $branchId, 'capability'),
                ];
            }
        }

        return $this->answered[$userId] = $data;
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
