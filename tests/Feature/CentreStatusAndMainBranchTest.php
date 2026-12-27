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
 * A centre is open the moment it is made, and one branch is the main one.
 *
 * What is checked: a centre is active the moment it is created - nobody is left above it
 * to approve it - and the "main branch" flag moves from one branch to the next instead of
 * being added to a second.
 */
final class CentreStatusAndMainBranchTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_a_new_centre_opens_active(): void
    {
        $founder = $this->makeUser();
        $this->authenticate($founder);

        $providerId = (string) $this->postJson('/api/v1/providers', [
            'provider_type' => 'clinic',
            'legal_name' => 'Itqan LLC',
            'display_name' => 'إتقان',
        ])->assertCreated()->json('provider.id');

        $this->assertSame('active', DB::table('providers')->where('id', $providerId)->value('status'));
    }

    public function test_a_second_centre_opens_active_too(): void
    {
        // The product is one centre per deployment and no layer above it: nobody is left
        // to approve a centre, so a centre that waited for approval would wait for ever.
        $second = $this->makeUser();
        $this->authenticate($second);

        $providerId = (string) $this->postJson('/api/v1/providers', [
            'provider_type' => 'clinic',
            'legal_name' => 'Second LLC',
            'display_name' => 'Second',
        ])->assertCreated()->json('provider.id');

        $this->assertSame('active', DB::table('providers')->where('id', $providerId)->value('status'));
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
