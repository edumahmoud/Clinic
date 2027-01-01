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
 * The branch each doctor is filed under.
 *
 * The screen that binds a service to a branch asks the catalogue who works in that
 * branch, and the answer cannot come from the offerings: a doctor with no offering there
 * yet is exactly the doctor someone is about to add.
 */
final class CatalogueDoctorBranchTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_a_doctor_answers_with_their_own_branch(): void
    {
        $provider = $this->makeProvider();
        $supervisor = $this->supervisorFor($provider);
        $main = $this->makeBranch($provider, 'MAIN');
        $service = $this->makeService($provider);

        $userId = $this->makeUser();
        $this->makeMembership($provider, $userId);
        $doctor = $this->makeDoctorProfile($userId);
        $this->makeOffering($provider, $main, $doctor, $service);

        $this->authenticate($supervisor);

        $rows = $this->getJson("/api/v1/providers/{$provider}/catalogue")->assertOk()->json('doctors');
        $branch = array_column($rows, 'branch_id', 'id')[$doctor] ?? null;

        $this->assertSame($main, $branch);
    }

    public function test_a_provider_wide_doctor_answers_with_no_branch(): void
    {
        $provider = $this->makeProvider();
        $supervisor = $this->supervisorFor($provider);
        $this->makeBranch($provider, 'MAIN');

        $userId = $this->makeUser();
        $this->makeMembership($provider, $userId);
        $doctor = $this->makeDoctorProfile($userId);
        $this->makeAffiliation($provider, $doctor, null);

        $this->authenticate($supervisor);

        $rows = $this->getJson("/api/v1/providers/{$provider}/catalogue")->assertOk()->json('doctors');
        $branches = array_column($rows, 'branch_id', 'id');

        // Null is the answer for "works everywhere", and the screen reads it that way. The
        // key is checked first: ?? would read the null answer as a missing doctor.
        $this->assertArrayHasKey($doctor, $branches);
        $this->assertNull($branches[$doctor]);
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

        $this->withToken((string) $user->createToken('doctor-branch-test')->plainTextToken);
    }
}
