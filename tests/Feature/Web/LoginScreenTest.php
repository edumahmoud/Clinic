<?php

declare(strict_types=1);

namespace Tests\Feature\Web;

use App\Livewire\ClinicAdmin;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * The sign-in page draws the centre's identity, and the centre decides how.
 *
 * The layout is the approved mockup: the logo and the name sit inside the card, the
 * form is two fields and one button, and the errors appear under the field that caused
 * them. The size and the place come from the centre, so every sign-in page this
 * deployment serves shows the same thing.
 */
final class LoginScreenTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    private function centreWithLogo(array $attributes = []): string
    {
        $provider = $this->makeProvider();

        DB::table('provider_logos')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $provider,
            'mime_type' => 'image/png',
            'byte_size' => 68,
            'bytes_base64' => base64_encode('png-bytes'),
            'checksum' => hash('sha256', 'png-bytes'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if ($attributes !== []) {
            DB::table('providers')->where('id', $provider)->update($attributes);
        }

        config(['clinic.provider_id' => $provider]);

        return $provider;
    }

    public function test_the_sign_in_page_carries_the_centre_logo_and_name(): void
    {
        $provider = $this->centreWithLogo(['logo_size' => 'large', 'logo_position' => 'inside_card']);

        $this->get('/login')
            ->assertOk()
            ->assertSee('logo-lg', false)
            ->assertSee('/providers/'.$provider.'/logo', false)
            ->assertSee(__('app.auth.first_sign_in_hint'));
    }

    public function test_a_centre_without_a_logo_shows_its_name_alone(): void
    {
        $provider = $this->makeProvider();
        config(['clinic.provider_id' => $provider]);

        $this->get('/login')
            ->assertOk()
            ->assertSee((string) DB::table('providers')->where('id', $provider)->value('display_name'))
            ->assertDontSee('/logo?v=', false);
    }

    public function test_the_english_sign_in_page_is_left_to_right(): void
    {
        $this->centreWithLogo();

        // The switch stores the choice in the session; the request reads it from there.
        $this->withSession(['locale' => 'en'])
            ->get('/login')
            ->assertOk()
            ->assertSee('dir="ltr"', false)
            ->assertSee(__('app.sign_in', [], 'en'));
    }

    public function test_the_manager_saves_the_size_and_the_place_and_the_page_follows(): void
    {
        $provider = $this->centreWithLogo();

        $supervisor = User::query()->findOrFail($this->supervisorFor($provider));
        $this->actingAs($supervisor);

        Livewire::test(ClinicAdmin::class, ['provider' => $provider])
            ->set('logoSize', 'small')
            ->set('logoPosition', 'top_right')
            ->call('saveLogoAppearance')
            ->assertSee(__('app.admin.logo_appearance_saved'));

        $row = (array) DB::table('providers')->where('id', $provider)->first(['logo_size', 'logo_position']);

        $this->assertSame('small', $row['logo_size']);
        $this->assertSame('top_right', $row['logo_position']);

        // The sign-in page reads the choice, not a constant. A signed-in session is sent
        // away from the guest page, so the check runs signed out.
        $this->app['auth']->guard('web')->logout();

        $this->get('/login')->assertOk()->assertSee('logo-sm', false)->assertSee('is-right', false);
    }

    public function test_the_sign_in_form_opens_without_an_error_state(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertDontSee('class="field has-error', false)
            ->assertDontSee('aria-invalid', false);
    }

    public function test_a_centre_without_a_logo_is_not_offered_the_settings(): void
    {
        $provider = $this->makeProvider();
        $supervisor = User::query()->findOrFail($this->supervisorFor($provider));
        $this->actingAs($supervisor);

        Livewire::test(ClinicAdmin::class, ['provider' => $provider])
            ->assertDontSee(__('app.admin.logo_size'));
    }

    /** The supervisor whose session opens the setup screen. */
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
}
