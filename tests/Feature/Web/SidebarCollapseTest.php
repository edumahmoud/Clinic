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
 * The sidebar folds to its icons.
 *
 * The button and the state it keeps are in the shell on every screen the app draws; the
 * folding itself is CSS, so what a test can hold is that the control and the stored
 * preference are always there to be used.
 */
final class SidebarCollapseTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_every_screen_carries_the_fold_button_and_the_state_it_keeps(): void
    {
        $provider = $this->makeProvider();
        $user = $this->makeUser();
        $membershipId = $this->makeMembership($provider, $user);

        DB::table('provider_role_assignments')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $provider,
            'membership_id' => $membershipId,
            'role' => 'provider_supervisor',
            'status' => 'active',
            'starts_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs(User::query()->findOrFail($user));

        $this->get('/app')
            ->assertOk()
            ->assertSee('data-nav-collapse', false)
            ->assertSee('clinicflow-nav', false)
            ->assertSee(__('app.nav.collapse'))
            ->assertSee('nav-label', false);
    }
}
