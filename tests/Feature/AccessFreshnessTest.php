<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * A change to who may do what is seen by the very next request.
 *
 * The answers a request keeps for itself must never outlive it: taking a capability
 * away, giving one, or suspending the provider all have to land on the next request,
 * first time, with no retry. These requests run one after another in the same process,
 * which is the same situation a kept-alive connection puts the application in.
 */
final class AccessFreshnessTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_taking_a_capability_away_is_seen_by_the_very_next_request(): void
    {
        $provider = $this->makeProvider();
        $employee = $this->makeUser();
        $membershipId = $this->makeMembership($provider, $employee);
        $this->makeCapabilityGrant($provider, $membershipId, 'operations');

        $this->authenticate($employee);
        $this->getJson('/api/v1/providers/'.$provider.'/appointments')->assertOk();

        // The supervisor takes it away, the way the screen does it.
        DB::table('provider_capability_assignments')
            ->where('provider_id', $provider)
            ->where('membership_id', $membershipId)
            ->where('capability', 'operations')
            ->update(['revoked_at' => now()]);

        $this->authenticate($employee);
        $this->getJson('/api/v1/providers/'.$provider.'/appointments')->assertForbidden();
    }

    public function test_granting_a_capability_works_from_the_very_first_request(): void
    {
        $provider = $this->makeProvider();
        $employee = $this->makeUser();
        $membershipId = $this->makeMembership($provider, $employee);

        $this->authenticate($employee);
        $this->getJson('/api/v1/providers/'.$provider.'/appointments')->assertForbidden();

        $this->makeCapabilityGrant($provider, $membershipId, 'operations');

        $this->authenticate($employee);
        $this->getJson('/api/v1/providers/'.$provider.'/appointments')->assertOk();
    }

    public function test_suspending_the_provider_is_seen_by_the_very_next_request(): void
    {
        $provider = $this->makeProvider();
        $employee = $this->makeUser();
        $membershipId = $this->makeMembership($provider, $employee);
        $this->makeCapabilityGrant($provider, $membershipId, 'operations');

        $this->authenticate($employee);
        $this->getJson('/api/v1/providers/'.$provider.'/appointments')->assertOk();

        DB::table('providers')->where('id', $provider)->update(['status' => 'suspended']);

        $this->authenticate($employee);
        $this->getJson('/api/v1/providers/'.$provider.'/appointments')->assertForbidden();

        DB::table('providers')->where('id', $provider)->update(['status' => 'active']);

        $this->authenticate($employee);
        $this->getJson('/api/v1/providers/'.$provider.'/appointments')->assertOk();
    }

    /** The token the API reads, with the guards forgotten so the switch takes effect. */
    private function authenticate(string $userId): void
    {
        $user = User::query()->findOrFail($userId);

        $this->app['auth']->forgetGuards();

        $this->withToken((string) $user->createToken('access-freshness-test')->plainTextToken);
    }
}
