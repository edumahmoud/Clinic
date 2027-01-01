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
 * The branch the console picked narrows the doctors to the ones it sells there.
 *
 * The rail's branch filter was a label and nothing else: no endpoint read the branch, so
 * every list stayed the same whichever branch was chosen.
 */
final class CatalogueBranchFilterTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_the_catalogue_answers_every_doctor_without_a_branch_and_the_branch_ones_with_it(): void
    {
        $provider = $this->makeProvider();
        $supervisor = $this->supervisorFor($provider);
        $main = $this->makeBranch($provider, 'MAIN');
        $second = $this->makeBranch($provider, 'SECOND');
        $service = $this->makeService($provider);

        [$firstDoctor, $secondDoctor] = $this->twoDoctorsAt($provider, $service, $main, $second);

        $this->authenticate($supervisor);

        $all = $this->getJson("/api/v1/providers/{$provider}/catalogue")->assertOk();
        $this->assertEqualsCanonicalizing(
            [$firstDoctor, $secondDoctor],
            array_column($all->json('doctors'), 'id'),
        );

        $atSecond = $this->getJson("/api/v1/providers/{$provider}/catalogue?branch_id={$second}")->assertOk();
        $this->assertSame([$secondDoctor], array_column($atSecond->json('doctors'), 'id'));
        $this->assertSame($second, $atSecond->json('branch_id'));

        // A branch that is not this centre's names nobody rather than everybody.
        $elsewhere = $this->getJson("/api/v1/providers/{$provider}/catalogue?branch_id=".Str::uuid())->assertOk();
        $this->assertSame([], $elsewhere->json('doctors'));
    }

    public function test_the_prices_follow_the_branch_too(): void
    {
        $provider = $this->makeProvider();
        $supervisor = $this->supervisorFor($provider);
        $main = $this->makeBranch($provider, 'MAIN');
        $second = $this->makeBranch($provider, 'SECOND');
        $service = $this->makeService($provider);

        $this->twoDoctorsAt($provider, $service, $main, $second);

        $this->authenticate($supervisor);

        $all = $this->getJson("/api/v1/providers/{$provider}/catalogue")->assertOk();
        $this->assertCount(2, $all->json('offerings'));

        // An offering is a doctor, a service and a branch: one branch's page prices the
        // service for that branch alone.
        $atMain = $this->getJson("/api/v1/providers/{$provider}/catalogue?branch_id={$main}")->assertOk();
        $this->assertCount(1, $atMain->json('offerings'));
        $this->assertSame($main, $atMain->json('offerings.0.branch_id'));
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function twoDoctorsAt(string $provider, string $service, string $main, string $second): array
    {
        $firstUser = $this->makeUser();
        $this->makeMembership($provider, $firstUser);
        $first = $this->makeDoctorProfile($firstUser);
        $this->makeOffering($provider, $main, $first, $service);

        $secondUser = $this->makeUser();
        $this->makeMembership($provider, $secondUser);
        $secondDoctor = $this->makeDoctorProfile($secondUser);
        $this->makeOffering($provider, $second, $secondDoctor, $service);

        return [$first, $secondDoctor];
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
        ]);

        return $userId;
    }

    private function authenticate(string $userId): void
    {
        $user = User::query()->findOrFail($userId);

        $this->app['auth']->forgetGuards();

        $this->withToken((string) $user->createToken('catalogue-branch-test')->plainTextToken);
    }
}
