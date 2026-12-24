<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * A supervisor runs the centre, so the centre's work is theirs.
 *
 * Onboarding used to write the membership and the supervisor role and no capability
 * rows at all, which left the owner of a centre able to open the call screen and be
 * refused every button on it - the call actions ask for the `booking` grant directly,
 * and a role is not a grant. The clinical file is not in this set: reading a patient's
 * record is the care relationship's, not the owner's.
 */
return new class extends Migration
{
    /** @var array<int, string> */
    private array $capabilities = ['booking', 'operations', 'finance', 'collection', 'reports', 'staff'];

    public function up(): void
    {
        $supervisors = DB::table('provider_role_assignments as r')
            ->join('provider_memberships as m', 'm.id', '=', 'r.membership_id')
            ->where('r.role', 'provider_supervisor')
            ->where('r.status', 'active')
            ->whereNull('r.revoked_at')
            ->where('m.status', 'active')
            ->get(['r.provider_id', 'r.membership_id', 'm.user_id']);

        $now = now();

        foreach ($supervisors as $supervisor) {
            foreach ($this->capabilities as $capability) {
                $exists = DB::table('provider_capability_assignments')
                    ->where('provider_id', (string) $supervisor->provider_id)
                    ->where('membership_id', (string) $supervisor->membership_id)
                    ->where('capability', $capability)
                    ->where('status', 'active')
                    ->whereNull('revoked_at')
                    ->exists();

                if ($exists) {
                    continue;
                }

                DB::table('provider_capability_assignments')->insert([
                    'id' => (string) Str::uuid(),
                    'provider_id' => (string) $supervisor->provider_id,
                    'membership_id' => (string) $supervisor->membership_id,
                    'capability' => $capability,
                    'source' => 'role_default',
                    'branch_id' => null,
                    'status' => 'active',
                    'starts_at' => $now,
                    'granted_by_user_id' => $supervisor->user_id === null ? null : (string) $supervisor->user_id,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        // Only the rows this shape wrote: a grant somebody made by name stays.
        DB::table('provider_capability_assignments')
            ->where('source', 'role_default')
            ->whereNull('branch_id')
            ->whereIn('capability', $this->capabilities)
            ->whereIn('membership_id', function ($sub): void {
                $sub->select('membership_id')
                    ->from('provider_role_assignments')
                    ->where('role', 'provider_supervisor');
            })
            ->delete();
    }
};
