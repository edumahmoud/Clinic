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
 * A press is never swallowed, and the screen says what happened.
 *
 * The guard on the press was removed: every attempt to mark a button busy around the
 * request left screens where nothing answered at all. What a test can hold now is that
 * the script cancels no press and hides no button, that the page still carries the host
 * the answer is said in, and that the server reports its own time so a slow screen can
 * be diagnosed rather than guessed at.
 */
final class ActionFeedbackTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_the_sign_in_page_carries_the_dialog_host_and_its_close_word(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('id="dialog"', false)
            ->assertSee('data-dialog-close', false)
            ->assertDontSee('app.close', false);
    }

    public function test_the_script_never_swallows_a_press(): void
    {
        $script = (string) file_get_contents(public_path('js/clinicflow.js'));

        // A press the script cancels is a screen that looks dead, and a button the
        // script disables swallows the click that follows the press. Neither is here:
        // the request runs, and the answer is what the person sees.
        $this->assertStringNotContainsString('preventDefault', $script);
        $this->assertStringNotContainsString('stopImmediatePropagation', $script);
        $this->assertStringNotContainsString('.disabled = true', $script);

        // The busy mark used to take the pointer away from the button, so the click that
        // follows the press never reached it and the screen did nothing at all.
        $this->assertStringNotContainsString('pointer-events', (string) file_get_contents(public_path('css/clinicflow.css')));
    }

    public function test_the_dialog_close_word_exists_in_every_language(): void
    {
        foreach (['ar', 'ar-EG', 'en'] as $locale) {
            app()->setLocale($locale);

            $this->assertNotSame('app.close', __('app.close'), "Missing app.close in {$locale}.");
        }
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
