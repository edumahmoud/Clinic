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
 * A press says it is working, and the screen says what happened.
 *
 * The lock and the toast are one script on every screen; what a test can hold is that
 * the page carries the host they speak through, and that the server reports its own
 * time so a slow screen can be diagnosed rather than guessed at.
 */
final class ActionFeedbackTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_the_sign_in_page_carries_the_dialog_host_and_the_slow_message(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('id="dialog"', false)
            ->assertSee('data-slow-message', false);
    }

    public function test_the_script_never_disables_the_button_it_is_waiting_on(): void
    {
        $script = (string) file_get_contents(public_path('js/clinicflow.js'));

        // A disabled submit button swallows the click that follows the press: the form
        // never submits and every screen looks dead. The busy state is drawn, not disabled.
        $this->assertStringNotContainsString('.disabled = true', $script);
        $this->assertStringContainsString('pointer-events: none', (string) file_get_contents(public_path('css/clinicflow.css')));
    }

    public function test_every_page_reports_its_own_time_and_query_count(): void
    {
        $response = $this->get('/login');

        $response->assertOk();

        $header = (string) $response->headers->get('Server-Timing');

        $this->assertStringContainsString('app;dur=', $header);
        $this->assertStringContainsString('db;dur=', $header);
        $this->assertStringContainsString('queries', $header);
    }

    public function test_the_clinic_screen_offers_the_logo_as_one_button_and_a_file_name(): void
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

        // The logo lives on the clinic's own details page now, not on the people screen.
        $this->get('/app/settings')
            ->assertOk()
            ->assertSee('file-input', false)
            ->assertSee('id="logo-file"', false)
            ->assertSee(__('app.admin.choose_logo_file'));
    }
}
