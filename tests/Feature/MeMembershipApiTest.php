<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * The memberships endpoint the web reads to open the right dashboard.
 *
 * It answers for the caller alone: their providers, the branch scope of each grant,
 * the roles and capabilities that are effective right now, and the membership status
 * even when that status is not active.
 */
final class MeMembershipApiTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_it_returns_the_callers_provider_with_roles_and_capabilities(): void
    {
        $provider = $this->makeProvider();
        $user = $this->makeUser();
        $membership = $this->makeMembership($provider, $user);

        DB::table('provider_role_assignments')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $provider,
            'membership_id' => $membership,
            'role' => 'booking_employee',
            'status' => 'active',
            'starts_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->makeCapabilityGrant($provider, $membership, 'operations');

        $this->authenticate($user);

        $response = $this->getJson('/api/v1/me/memberships');

        $response->assertOk();
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.provider_id', $provider);
        $response->assertJsonPath('data.0.provider_name', 'Fixture Clinic');
        $response->assertJsonPath('data.0.membership_status', 'active');
        $response->assertJsonPath('data.0.roles', ['booking_employee']);
        $response->assertJsonPath('data.0.capabilities', ['operations']);
        $response->assertJsonPath('data.0.branch_id', null);
        $response->assertJsonPath('data.0.provider_wide', true);
    }

    public function test_the_callers_own_membership_carries_the_post_and_job_title(): void
    {
        $provider = $this->makeProvider();
        $user = $this->makeUser();
        $membership = $this->makeMembership($provider, $user);

        DB::table('provider_memberships')->where('id', $membership)->update([
            'post' => 'call_center',
            'job_title' => 'كول سنتر',
        ]);

        $this->authenticate($user);

        // The manager's team list already carried these; the member's own session did not,
        // so the console fell back to the role and read «استقبال وكول سنتر» for a phone line.
        $this->getJson('/api/v1/me/memberships')
            ->assertOk()
            ->assertJsonPath('data.0.post', 'call_center')
            ->assertJsonPath('data.0.job_title', 'كول سنتر');
    }

    public function test_a_branch_scoped_grant_carries_its_branch(): void
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $user = $this->makeUser();
        $membership = $this->makeMembership($provider, $user);

        DB::table('provider_capability_assignments')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $provider,
            'membership_id' => $membership,
            'capability' => 'operations',
            'branch_id' => $branch,
            'status' => 'active',
            'starts_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->authenticate($user);

        $response = $this->getJson('/api/v1/me/memberships');

        $response->assertOk();
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.branch_id', $branch);
        $response->assertJsonPath('data.0.branch_name', 'Fixture Branch');
        $response->assertJsonPath('data.0.provider_wide', false);
        $response->assertJsonPath('data.0.capabilities', ['operations']);
    }

    public function test_a_suspended_membership_is_listed_without_grants(): void
    {
        $provider = $this->makeProvider();
        $user = $this->makeUser();
        $membership = $this->makeMembership($provider, $user);
        $this->makeCapabilityGrant($provider, $membership, 'operations');

        DB::table('provider_memberships')->where('id', $membership)->update(['status' => 'suspended']);

        $this->authenticate($user);

        $response = $this->getJson('/api/v1/me/memberships');

        $response->assertOk();
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.membership_status', 'suspended');
        $response->assertJsonPath('data.0.roles', []);
        $response->assertJsonPath('data.0.capabilities', []);
    }

    public function test_a_user_with_no_memberships_gets_an_empty_list(): void
    {
        $this->authenticate($this->makeUser());

        $this->getJson('/api/v1/me/memberships')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_it_never_returns_another_users_memberships(): void
    {
        $provider = $this->makeProvider();
        $mine = $this->makeUser();
        $theirs = $this->makeUser();
        $this->makeMembership($provider, $theirs);

        $this->authenticate($mine);

        $this->getJson('/api/v1/me/memberships')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_it_requires_a_token(): void
    {
        $this->getJson('/api/v1/me/memberships')->assertUnauthorized();
    }

    private function authenticate(string $userId): void
    {
        $user = User::query()->findOrFail($userId);

        // The request guard caches the user it resolved, so switching accounts
        // inside one test needs the guards forgotten first.
        $this->app['auth']->forgetGuards();

        $this->withToken((string) $user->createToken('me-membership-api-test')->plainTextToken);
    }
}
