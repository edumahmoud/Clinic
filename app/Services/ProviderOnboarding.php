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
    /**
     * @param  array{provider_type: string, legal_name: string, display_name: string, name_ar?: string|null, name_en?: string|null, slogan?: string|null, brand_color?: string|null, country_code?: string, default_currency?: string}  $attributes
     */
    public function register(string $userId, array $attributes): string
    {
        return DB::transaction(function () use ($userId, $attributes): string {
            $providerId = (string) Str::uuid();
            $membershipId = (string) Str::uuid();
            $now = now();

            DB::table('providers')->insert([
                'id' => $providerId,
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
                'status' => 'pending',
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

            return $providerId;
        });
    }
}
