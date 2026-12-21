<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Authorization\ProviderAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * The accountant reads the centre's money and never moves it.
 *
 * The role is a membership grant like any other, so it travels with the member's
 * centres: an accountant invited to two centres reads both, and the reading stops at
 * the first write.
 */
final class AccountantRoleTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    private function accountant(string $providerId): string
    {
        $userId = $this->makeUser();
        $membershipId = (string) Str::uuid();

        DB::table('provider_memberships')->insert([
            'id' => $membershipId,
            'provider_id' => $providerId,
            'user_id' => $userId,
            'status' => 'active',
        ]);

        DB::table('provider_role_assignments')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $providerId,
            'membership_id' => $membershipId,
            'role' => 'accountant',
            'status' => 'active',
            'starts_at' => now(),
        ]);

        return $userId;
    }

    public function test_an_accountant_is_read_only_on_the_providers_money(): void
    {
        $provider = $this->makeProvider();
        $userId = $this->accountant($provider);

        $this->assertTrue((new ProviderAccess($userId))->isReadOnly($provider));
    }

    public function test_a_supervisor_is_not_read_only(): void
    {
        $provider = $this->makeProvider();
        $supervisor = $this->makeUser();
        $membershipId = $this->makeMembership($provider, $supervisor);

        DB::table('provider_role_assignments')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $provider,
            'membership_id' => $membershipId,
            'role' => 'provider_supervisor',
            'status' => 'active',
            'starts_at' => now(),
        ]);

        $this->assertFalse((new ProviderAccess($supervisor))->isReadOnly($provider));
    }
}
