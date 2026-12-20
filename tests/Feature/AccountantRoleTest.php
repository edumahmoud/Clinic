<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Authorization\ProviderAccess;
use App\Models\User;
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

    public function test_an_accountant_opens_the_money_screen(): void
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $userId = $this->accountant($provider);

        $this->actingAs(User::query()->findOrFail($userId))
            ->get('/app/finance/'.$provider)
            ->assertOk();

        $this->assertTrue((new ProviderAccess($userId))->isReadOnly($provider));
        $this->assertTrue($branch !== '');
    }

    public function test_an_accountant_cannot_open_the_desk(): void
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $userId = $this->accountant($provider);

        $this->actingAs(User::query()->findOrFail($userId))
            ->get('/app/desk/'.$provider.'/'.$branch)
            ->assertForbidden();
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
