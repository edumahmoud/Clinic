<?php

declare(strict_types=1);

namespace Tests\Database;

use App\Authorization\ProviderAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * What a user may do inside a provider is decided from the database rows, not
 * from anything the caller supplies. Each test here runs on MySQL 8.4.
 */
final class ProviderAccessTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_an_active_membership_with_a_supervisor_grant_resolves(): void
    {
        $provider = $this->makeProvider();
        $user = $this->makeUser();
        $membership = $this->makeMembership($provider, $user);
        $this->grantRole($provider, $membership, 'provider_supervisor');

        $access = new ProviderAccess($user);

        $this->assertTrue($access->isMember($provider));
        $this->assertTrue($access->hasRole($provider, 'provider_supervisor'));
        $this->assertFalse($access->hasRole($provider, 'doctor'));
    }

    public function test_a_membership_in_one_provider_grants_nothing_in_another(): void
    {
        $providerA = $this->makeProvider();
        $providerB = $this->makeProvider();
        $user = $this->makeUser();
        $membership = $this->makeMembership($providerA, $user);
        $this->grantRole($providerA, $membership, 'provider_supervisor');

        $access = new ProviderAccess($user);

        $this->assertFalse($access->isMember($providerB));
        $this->assertFalse($access->hasRole($providerB, 'provider_supervisor'));
        $this->assertSame(['roles' => [], 'capabilities' => []], $access->grantsFor($providerB));
    }

    public function test_an_expired_grant_does_not_resolve(): void
    {
        $provider = $this->makeProvider();
        $user = $this->makeUser();
        $membership = $this->makeMembership($provider, $user);
        $this->grantRole($provider, $membership, 'booking_employee', null, now()->subDays(10), now()->subDay());

        $access = new ProviderAccess($user);

        $this->assertFalse($access->hasRole($provider, 'booking_employee'));
    }

    public function test_a_revoked_capability_does_not_resolve(): void
    {
        $provider = $this->makeProvider();
        $user = $this->makeUser();
        $membership = $this->makeMembership($provider, $user);

        DB::table('provider_capability_assignments')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $provider,
            'membership_id' => $membership,
            'capability' => 'finance',
            'status' => 'active',
            'revoked_at' => now(),
        ]);

        $access = new ProviderAccess($user);

        $this->assertFalse($access->hasCapability($provider, 'finance'));
    }

    public function test_a_branch_scoped_grant_only_applies_to_that_branch(): void
    {
        $provider = $this->makeProvider();
        $user = $this->makeUser();
        $membership = $this->makeMembership($provider, $user);
        $branchOne = $this->makeBranch($provider, 'B1');
        $branchTwo = $this->makeBranch($provider, 'B2');
        $this->grantRole($provider, $membership, 'booking_employee', $branchOne);

        $access = new ProviderAccess($user);

        $this->assertTrue($access->hasRole($provider, 'booking_employee', $branchOne));
        $this->assertFalse($access->hasRole($provider, 'booking_employee', $branchTwo));
        // A branch-scoped grant is not a provider-wide grant.
        $this->assertFalse($access->hasRole($provider, 'booking_employee'));
    }

    public function test_a_suspended_membership_grants_nothing(): void
    {
        $provider = $this->makeProvider();
        $user = $this->makeUser();
        $membership = $this->makeMembership($provider, $user);
        $this->grantRole($provider, $membership, 'provider_supervisor');
        DB::table('provider_memberships')->where('id', $membership)->update(['status' => 'suspended']);

        $access = new ProviderAccess($user);

        $this->assertFalse($access->isMember($provider));
        $this->assertFalse($access->hasRole($provider, 'provider_supervisor'));
    }

    private function grantRole(string $providerId, string $membershipId, string $role, ?string $branchId = null, mixed $startsAt = null, mixed $endsAt = null): void
    {
        DB::table('provider_role_assignments')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $providerId,
            'membership_id' => $membershipId,
            'role' => $role,
            'branch_id' => $branchId,
            'status' => 'active',
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
        ]);
    }
}
