<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The platform's own administrator, as a row.
 *
 * Platform authority cannot be handed out over HTTP - somebody has to hold it first -
 * so the grant is written by the two doors that may make the first administrator: the
 * first-run setup, and the operator's console command. Both write the same row through
 * this class, so neither can leave a founder without the grant the rest of the product
 * reads: `ProviderOnboarding` asks it before it decides whether a new centre starts
 * active, and the platform screens ask it on every request.
 */
final class PlatformAdminGrant
{
    /** Grants the role, or brings a revoked or expired one back to active. */
    public function grant(string $userId, ?string $grantedByUserId = null): void
    {
        $now = now();

        $existing = DB::table('platform_role_assignments')
            ->where('user_id', $userId)
            ->where('role', 'platform_admin')
            ->value('id');

        if (is_string($existing)) {
            DB::table('platform_role_assignments')
                ->where('id', $existing)
                ->update([
                    'status' => 'active',
                    'revoked_at' => null,
                    'ends_at' => null,
                    'updated_at' => $now,
                ]);

            return;
        }

        DB::table('platform_role_assignments')->insert([
            'id' => (string) Str::uuid(),
            'user_id' => $userId,
            'role' => 'platform_admin',
            'status' => 'active',
            'starts_at' => $now,
            'granted_by_user_id' => $grantedByUserId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }
}
