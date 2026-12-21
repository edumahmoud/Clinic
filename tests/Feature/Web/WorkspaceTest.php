<?php

declare(strict_types=1);

namespace Tests\Feature\Web;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * The workspace screen lists the memberships the same query the API serves, so a person
 * sees exactly the clinics and branches their grants cover, and nothing more.
 */
final class WorkspaceTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_it_lists_the_clinics_and_branches_the_caller_belongs_to(): void
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $user = $this->makeUser();
        $membership = $this->makeMembership($provider, $user);
        $this->grantOperations($provider, $membership, $branch);

        $this->actingAs(User::query()->findOrFail($user));

        $this->get('/app')
            ->assertOk()
            ->assertSee('Fixture Clinic')
            ->assertSee(__('app.open_desk'));
    }

    public function test_a_person_with_no_membership_is_told_so(): void
    {
        $this->actingAs(User::query()->findOrFail($this->makeUser()));

        $this->get('/app')->assertOk()->assertSee(__('app.no_workspace'));
    }

    public function test_the_dashboard_carries_the_numbers_and_not_the_desks_own_steps(): void
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $user = $this->makeUser();
        $membership = $this->makeMembership($provider, $user);
        $this->grantOperations($provider, $membership, $branch);

        $this->actingAs(User::query()->findOrFail($user));

        // The dashboard shows the day's totals and the team. The desk's own steps belong
        // to the desk, and a section is not drawn on top of another section's page.
        $this->get('/app')
            ->assertOk()
            ->assertSee(__('app.today.appointments'))
            ->assertSee(__('app.team_stats.doctors'))
            ->assertSee(__('app.team_stats.staff'))
            ->assertDontSee(__('app.desk.progress'));
    }

    private function grantOperations(string $providerId, string $membershipId, string $branchId): void
    {
        DB::table('provider_capability_assignments')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $providerId,
            'membership_id' => $membershipId,
            'capability' => 'operations',
            'branch_id' => $branchId,
            'status' => 'active',
            'starts_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
