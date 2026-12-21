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
 * The centre a platform administrator opens is open, and one branch is the main one.
 *
 * What is checked: a centre created by somebody who runs the platform is active at once,
 * one created by anybody else still waits for approval, and the "main branch" flag moves
 * from one branch to the next instead of being added to a second.
 */
final class CentreStatusAndMainBranchTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_the_platform_administrator_opens_a_centre_that_is_already_active(): void
    {
        $founder = $this->makeUser();
        $this->makePlatformAdmin($founder);
        $this->authenticate($founder);

        $providerId = (string) $this->postJson('/api/v1/providers', [
            'provider_type' => 'clinic',
            'legal_name' => 'Itqan LLC',
            'display_name' => 'إتقان',
        ])->assertCreated()->json('provider.id');

        $this->assertSame('active', DB::table('providers')->where('id', $providerId)->value('status'));
    }

    public function test_anybody_else_still_waits_for_approval(): void
    {
        $founder = $this->makeUser();
        $this->authenticate($founder);

        $providerId = (string) $this->postJson('/api/v1/providers', [
            'provider_type' => 'clinic',
            'legal_name' => 'Waiting LLC',
            'display_name' => 'Waiting',
        ])->assertCreated()->json('provider.id');

        $this->assertSame('pending', DB::table('providers')->where('id', $providerId)->value('status'));
    }

    public function test_one_branch_is_the_main_one_and_the_flag_moves(): void
    {
        $provider = $this->makeProvider();
        $this->authenticate($this->supervisorFor($provider));

        $first = (string) $this->postJson("/api/v1/providers/{$provider}/branches", [
            'code' => 'MAIN', 'name' => 'الفرع الأول', 'is_primary' => true,
        ])->assertCreated()->json('branch_id');

        $second = (string) $this->postJson("/api/v1/providers/{$provider}/branches", [
            'code' => 'NASR', 'name' => 'الفرع الثاني',
        ])->assertCreated()->json('branch_id');

        $this->assertTrue((bool) DB::table('branches')->where('id', $first)->value('is_primary'));
        $this->assertFalse((bool) DB::table('branches')->where('id', $second)->value('is_primary'));

        // Moving it takes the flag off the first rather than giving the centre two.
        $this->patchJson("/api/v1/providers/{$provider}/branches/{$second}", ['is_primary' => true])
            ->assertOk();

        $this->assertFalse((bool) DB::table('branches')->where('id', $first)->value('is_primary'));
        $this->assertTrue((bool) DB::table('branches')->where('id', $second)->value('is_primary'));

        // And the list a screen reads says which one it is.
        $listed = $this->getJson("/api/v1/providers/{$provider}/branches")->assertOk()->json('data');
        $main = array_values(array_filter($listed, static fn (array $row): bool => ($row['is_primary'] ?? false) === true));

        $this->assertCount(1, $main);
        $this->assertSame($second, $main[0]['id']);
        $this->assertSame('NASR', $main[0]['code']);
        $this->assertSame('active', $main[0]['status']);
    }

    private function makePlatformAdmin(string $userId): void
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

        $this->withToken((string) $user->createToken('centre-status-test')->plainTextToken);
    }
}
