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
 * The branch filter on the audit trail.
 *
 * What is checked: without a branch the log answers every branch; with one it answers
 * only that branch's rows; a branch of another provider is refused instead of answered
 * with an empty page; and a row with no branch stays out of a branch's page.
 */
final class AuditLogBranchFilterTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_without_a_branch_the_log_holds_every_branch(): void
    {
        [$provider, $supervisor, $main, $second] = $this->fixtures();
        $this->entry($provider, $main, 'appointment.created');
        $this->entry($provider, $second, 'appointment.cancelled');
        $this->entry($provider, null, 'provider.updated');

        $this->authenticate($supervisor);

        $this->getJson("/api/v1/providers/{$provider}/audit-log")
            ->assertOk()
            ->assertJsonPath('meta.total', 3);
    }

    public function test_a_branch_shows_only_its_own_rows(): void
    {
        [$provider, $supervisor, $main, $second] = $this->fixtures();
        $this->entry($provider, $main, 'appointment.created');
        $this->entry($provider, $second, 'appointment.cancelled');
        $this->entry($provider, null, 'provider.updated');

        $this->authenticate($supervisor);

        $this->getJson("/api/v1/providers/{$provider}/audit-log?branch_id={$main}")
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.action', 'appointment.created')
            ->assertJsonPath('data.0.branch_id', $main);
    }

    public function test_a_branch_of_another_provider_is_refused(): void
    {
        [$provider, $supervisor] = $this->fixtures();
        $stranger = $this->makeProvider();
        $strangerBranch = $this->makeBranch($stranger, 'OTHER');
        $this->entry($provider, null, 'provider.updated');

        $this->authenticate($supervisor);

        // The API answers 404 with its own Arabic sentence for a branch that is not ours,
        // so the test holds the status and not the wording.
        $this->getJson("/api/v1/providers/{$provider}/audit-log?branch_id={$strangerBranch}")
            ->assertNotFound();
    }

    /** @return array{0: string, 1: string, 2: string, 3: string} */
    private function fixtures(): array
    {
        $provider = $this->makeProvider();
        $supervisor = $this->supervisorFor($provider);
        $main = $this->makeBranch($provider, 'MAIN');
        $second = $this->makeBranch($provider, 'SECOND');

        return [$provider, $supervisor, $main, $second];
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

        $this->withToken((string) $user->createToken('audit-log-test')->plainTextToken);
    }

    private function entry(string $provider, ?string $branch, string $action): void
    {
        DB::table('provider_audit_log')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $provider,
            'actor_user_id' => null,
            'actor_role' => 'provider_supervisor',
            'action' => $action,
            'entity_type' => 'appointment',
            'entity_id' => (string) Str::uuid(),
            'branch_id' => $branch,
            'occurred_at' => now(),
        ]);
    }
}
