<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * A doctor account without a doctor profile cannot open the clinical screens: the
 * screen looks the profile up from the signed-in account and refuses when there is
 * none. Two accounts seeded before the web flow registered profiles are in that state.
 *
 * This gives each of them a profile, and the affiliation the profile needs, so the
 * account works. The licence number is a placeholder in the reserved 9-series: it
 * satisfies the shape and the uniqueness the column demands, and it is meant to be
 * replaced with the real syndicate number.
 */
return new class extends Migration
{
    public function up(): void
    {
        $rows = DB::table('provider_memberships as m')
            ->join('provider_role_assignments as r', function ($join): void {
                $join->on('r.membership_id', '=', 'm.id')->on('r.provider_id', '=', 'm.provider_id');
            })
            ->leftJoin('doctor_profiles as d', 'd.user_id', '=', 'm.user_id')
            ->where('m.status', 'active')
            ->where('r.role', 'doctor')
            ->where('r.status', 'active')
            ->whereNull('d.id')
            ->get(['m.provider_id', 'm.user_id']);

        $now = now();
        $sequence = 1;

        foreach ($rows as $row) {
            /** @var array<string, mixed> $data */
            $data = (array) $row;

            $license = '9'.str_pad((string) $sequence, 7, '0', STR_PAD_LEFT);

            while (DB::table('doctor_profiles')->where('license_number', $license)->exists()) {
                $sequence++;
                $license = '9'.str_pad((string) $sequence, 7, '0', STR_PAD_LEFT);
            }

            $profileId = (string) Str::uuid();

            DB::table('doctor_profiles')->insert([
                'id' => $profileId,
                'user_id' => (string) $data['user_id'],
                'license_number' => $license,
                'license_authority' => null,
                'verification_status' => 'verified',
                'verified_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('doctor_affiliations')->insert([
                'id' => (string) Str::uuid(),
                'provider_id' => (string) $data['provider_id'],
                'doctor_profile_id' => $profileId,
                'branch_id' => null,
                'status' => 'active',
                'verification_status' => 'verified',
                'starts_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $sequence++;
        }
    }

    public function down(): void
    {
        // The profiles are real rows the accounts now use: nothing is removed here.
    }
};
