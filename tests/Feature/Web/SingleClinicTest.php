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
 * One centre per deployment.
 *
 * The product is a single clinic's system: the centre comes from configuration, the
 * dashboard opens on it, and the web surface has no clinic list, no provider picker and
 * no platform screen. A deployment that names no centre keeps the workspace list, which
 * is what a development database without a seed needs.
 */
final class SingleClinicTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_the_dashboard_opens_on_the_configured_centre_for_its_staff(): void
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

        config(['clinic.provider_id' => $provider]);

        $this->actingAs(User::query()->findOrFail($user));

        // No list to choose from: the desk of the configured centre is the dashboard.
        $this->get('/app')->assertRedirect(route('desk', ['provider' => $provider, 'branch' => $branch]));
    }

    public function test_a_manager_lands_on_the_clinic_screen_of_that_centre(): void
    {
        $provider = $this->makeProvider();
        $user = $this->makeUser();
        $membership = $this->makeMembership($provider, $user);

        DB::table('provider_role_assignments')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $provider,
            'membership_id' => $membership,
            'role' => 'provider_supervisor',
            'branch_id' => null,
            'status' => 'active',
            'starts_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        config(['clinic.provider_id' => $provider]);

        $this->actingAs(User::query()->findOrFail($user));

        $this->get('/app')->assertRedirect(route('admin', ['provider' => $provider]));
    }

    public function test_a_patient_lands_on_their_own_visits(): void
    {
        $provider = $this->makeProvider();
        $user = $this->makeUser();

        config(['clinic.provider_id' => $provider]);

        $this->actingAs(User::query()->findOrFail($user));

        $this->get('/app')->assertRedirect(route('patient.appointments'));
    }

    public function test_a_deployment_that_names_no_centre_keeps_the_workspace_list(): void
    {
        config(['clinic.provider_id' => null]);

        $this->actingAs(User::query()->findOrFail($this->makeUser()));

        $this->get('/app')->assertOk()->assertSee(__('app.no_workspace'));
    }
}
