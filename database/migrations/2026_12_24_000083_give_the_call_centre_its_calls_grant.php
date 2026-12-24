<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The phone line takes the calls, and now it says so.
 *
 * Claiming a visit and recording the patient's answer used to ask for the `booking`
 * grant, which both desks hold: the only thing that told a call-centre member apart
 * from the desk was that the desk also had `operations`, so a desk member could take a
 * call and a call-centre member given operations would lose the call screen. A grant
 * does that job now, and the two posts are told apart by what they hold.
 *
 * Existing call-centre members keep their work: this gives them the grant the post now
 * carries. A member on any other post is untouched - the desk must not take calls.
 */
return new class extends Migration
{
    public function up(): void
    {
        // The table carries the vocabulary as a check constraint, so the new grant has to
        // be in it before a single row can name it.
        DB::statement('ALTER TABLE provider_capability_assignments DROP CHECK provider_capability_assignments_capability_chk');
        DB::statement("ALTER TABLE provider_capability_assignments ADD CONSTRAINT provider_capability_assignments_capability_chk CHECK (capability IN ('finance','collection','clinical','staff','reports','operations','booking','calls'))");

        $members = DB::table('provider_memberships')
            ->where('post', 'call_center')
            ->where('status', 'active')
            ->get(['id', 'provider_id', 'user_id']);

        $now = now();

        foreach ($members as $member) {
            $exists = DB::table('provider_capability_assignments')
                ->where('provider_id', (string) $member->provider_id)
                ->where('membership_id', (string) $member->id)
                ->where('capability', 'calls')
                ->where('status', 'active')
                ->whereNull('revoked_at')
                ->exists();

            if ($exists) {
                continue;
            }

            DB::table('provider_capability_assignments')->insert([
                'id' => (string) Str::uuid(),
                'provider_id' => (string) $member->provider_id,
                'membership_id' => (string) $member->id,
                'capability' => 'calls',
                'source' => 'role_default',
                'branch_id' => null,
                'status' => 'active',
                'starts_at' => $now,
                'granted_by_user_id' => $member->user_id === null ? null : (string) $member->user_id,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        // The constraint stays as it is: it names the vocabulary the code now uses, and a
        // down that removed `calls` from it would refuse the grants the code writes.

        DB::table('provider_capability_assignments')
            ->where('capability', 'calls')
            ->where('source', 'role_default')
            ->whereNull('branch_id')
            ->whereIn('membership_id', function ($sub): void {
                $sub->select('id')->from('provider_memberships')->where('post', 'call_center');
            })
            ->delete();
    }
};
