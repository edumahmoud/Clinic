<?php

declare(strict_types=1);

namespace App\Services;

use App\Authorization\AccessCache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Creates a provider together with its first membership and supervisor grant in
 * one transaction. Either all three rows exist or none do: a provider without a
 * supervisor would be unreachable, and a membership without a provider would
 * break the tenant key.
 */
final class ProviderOnboarding
{
    private function founderRunsThePlatform(string $userId): bool
    {
        return DB::table('platform_role_assignments')
            ->where('user_id', $userId)
            ->where('role', 'platform_admin')
            ->where('status', 'active')
            ->whereNull('revoked_at')
            ->exists();
    }

    /**
     * @param  array{provider_type: string, legal_name: string, display_name: string, name_ar?: string|null, name_en?: string|null, slogan?: string|null, brand_color?: string|null, country_code?: string, default_currency?: string}  $attributes
     */
    /**
     * What the centre's own supervisor is granted when the centre is created.
     *
     * Provider-wide, because a supervisor is: the same list a post may hold, minus
     * `clinical`, which is the doctor's and the care relationship's.
     */
    private const SUPERVISOR_CAPABILITIES = [
        'booking',
        'operations',
        'finance',
        'collection',
        'reports',
        'staff',
    ];

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function register(string $userId, array $attributes): string
    {
        return DB::transaction(function () use ($userId, $attributes): string {
            $providerId = (string) Str::uuid();
            $membershipId = (string) Str::uuid();
            $now = now();

            DB::table('providers')->insert([
                'id' => $providerId,
                // The short code printed on a card and said over the phone: the first
                // eight characters of the id, lower case, the same shape the backfill
                // migration wrote. A centre created after that migration would otherwise
                // have no public address at all.
                'public_code' => strtolower(substr(str_replace('-', '', $providerId), 0, 8)),
                'provider_type' => $attributes['provider_type'],
                'legal_name' => $attributes['legal_name'],
                'display_name' => $attributes['display_name'],
                'name_ar' => $attributes['name_ar'] ?? $attributes['display_name'],
                'name_en' => $attributes['name_en'] ?? $attributes['display_name'],
                'slogan' => isset($attributes['slogan']) && trim((string) $attributes['slogan']) !== ''
                    ? trim((string) $attributes['slogan'])
                    : null,
                'brand_color' => $attributes['brand_color'] ?? '#2d9189',
                'country_code' => $attributes['country_code'] ?? 'EG',
                'default_currency' => $attributes['default_currency'] ?? 'EGP',
                // The first account of a deployment is the platform's own administrator:
                // the centre they open is theirs to use at once, and asking them to approve
                // themselves would leave the deployment unable to book anything at all.
                'status' => $this->founderRunsThePlatform($userId) ? 'active' : 'pending',
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('provider_memberships')->insert([
                'id' => $membershipId,
                'provider_id' => $providerId,
                'user_id' => $userId,
                'status' => 'active',
                'starts_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            app(AccessCache::class)->flush();

            DB::table('provider_role_assignments')->insert([
                'id' => (string) Str::uuid(),
                'provider_id' => $providerId,
                'membership_id' => $membershipId,
                'role' => 'provider_supervisor',
                'status' => 'active',
                'starts_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            // The supervisor runs the centre, so the centre's work is granted here and
            // not left to somebody remembering to hand it over: without these rows the
            // owner of a brand-new centre can open the call screen and be refused every
            // button on it. The clinical file is not in this set - reading a patient's
            // record is the care relationship's, not the owner's.
            foreach (self::SUPERVISOR_CAPABILITIES as $capability) {
                DB::table('provider_capability_assignments')->insert([
                    'id' => (string) Str::uuid(),
                    'provider_id' => $providerId,
                    'membership_id' => $membershipId,
                    'capability' => $capability,
                    'source' => 'role_default',
                    'branch_id' => null,
                    'status' => 'active',
                    'starts_at' => $now,
                    'granted_by_user_id' => $userId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            app(AccessCache::class)->flush();

            return $providerId;
        });
    }
}
