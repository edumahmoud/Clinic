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
 * Platform authority: an account-level grant that opens and closes providers.
 *
 * The point of these tests is that a clinic's own supervisor cannot do it, and that
 * the marketplace follows the decision.
 */
final class PlatformAdminApiTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_a_provider_supervisor_cannot_activate_their_own_provider(): void
    {
        $provider = $this->makeProvider();
        DB::table('providers')->where('id', $provider)->update(['status' => 'pending']);
        $this->authenticate($this->supervisorFor($provider));

        $this->postJson("/api/v1/providers/{$provider}/status", ['status' => 'active'])->assertForbidden();
        $this->getJson('/api/v1/platform/providers')->assertForbidden();

        $this->assertSame('pending', DB::table('providers')->where('id', $provider)->value('status'));
    }

    public function test_an_expired_grant_is_not_platform_authority(): void
    {
        $provider = $this->makeProvider();
        $user = $this->makeUser();

        DB::table('platform_role_assignments')->insert([
            'id' => (string) Str::uuid(),
            'user_id' => $user,
            'role' => 'platform_admin',
            'status' => 'active',
            'starts_at' => now()->subDays(30),
            'ends_at' => now()->subDay(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->authenticate($user);
        $this->postJson("/api/v1/providers/{$provider}/status", ['status' => 'active'])->assertForbidden();
    }

    public function test_a_platform_admin_sees_the_queue_and_opens_and_closes_a_provider(): void
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $service = $this->makeService($provider);
        $doctor = $this->makeDoctorProfile();
        $this->makeOffering($provider, $branch, $doctor, $service);
        $this->makeMembership($provider, $this->makeUser());

        DB::table('providers')->where('id', $provider)->update(['status' => 'pending']);

        $admin = $this->makeUser();
        $this->grantPlatformAdmin($admin);
        $this->authenticate($admin);

        $queue = $this->getJson('/api/v1/platform/providers?status=pending');

        $queue->assertOk();
        $queue->assertJsonPath('data.0.id', $provider);
        $queue->assertJsonPath('data.0.legal_name', 'Fixture Clinic LLC');
        $queue->assertJsonPath('data.0.members', 1);
        $queue->assertJsonPath('data.0.branches', 1);

        $this->getJson("/api/v1/marketplace/providers/{$provider}/offerings")->assertNotFound();

        $this->postJson("/api/v1/providers/{$provider}/status", ['status' => 'active'])
            ->assertOk()
            ->assertJsonPath('status', 'active');

        $this->assertNotNull(DB::table('providers')->where('id', $provider)->value('verified_at'));

        $this->getJson("/api/v1/marketplace/providers/{$provider}/offerings")
            ->assertOk()
            ->assertJsonPath('provider_id', $provider);

        $this->postJson("/api/v1/providers/{$provider}/status", ['status' => 'suspended'])->assertOk();

        $this->getJson("/api/v1/marketplace/providers/{$provider}/offerings")->assertNotFound();
        $this->getJson('/api/v1/marketplace/providers')
            ->assertOk()
            ->assertJsonMissing(['id' => $provider]);
    }

    public function test_an_unknown_provider_or_status_is_refused(): void
    {
        $admin = $this->makeUser();
        $this->grantPlatformAdmin($admin);
        $this->authenticate($admin);

        $this->postJson('/api/v1/providers/'.Str::uuid().'/status', ['status' => 'active'])
            ->assertNotFound()
            ->assertJsonPath('reason', 'provider_not_found');

        $provider = $this->makeProvider();
        $this->postJson("/api/v1/providers/{$provider}/status", ['status' => 'deleted'])->assertUnprocessable();
    }

    private function grantPlatformAdmin(string $userId): void
    {
        DB::table('platform_role_assignments')->insert([
            'id' => (string) Str::uuid(),
            'user_id' => $userId,
            'role' => 'platform_admin',
            'status' => 'active',
            'starts_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function supervisorFor(string $providerId): string
    {
        $userId = $this->makeUser();
        $membershipId = $this->makeMembership($providerId, $userId);

        DB::table('provider_role_assignments')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $providerId,
            'membership_id' => $membershipId,
            'role' => 'provider_supervisor',
            'status' => 'active',
            'starts_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $userId;
    }

    private function authenticate(string $userId): void
    {
        $user = User::query()->findOrFail($userId);

        $this->app['auth']->forgetGuards();

        $this->withToken((string) $user->createToken('platform-admin-test')->plainTextToken);
    }
}
