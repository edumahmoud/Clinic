<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * A supervisor made after the last backfill still runs the centre.
 *
 * The earlier migration granted the set to the supervisors that existed then. A supervisor
 * created later - an invite, a role edit, a test account - had the role and no capability
 * rows, so the booking route refused them in their own centre while the gate let them
 * through. This writes the set for every active supervisor still missing it, provider-wide,
 * on that provider only.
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
        // Nothing to undo: the rows are the supervisor's own, and a rollback that removed
        // them would take away buttons the person is using.
    }
};
