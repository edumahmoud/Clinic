<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Livewire\ClinicAdmin;
use App\Models\User;
use App\Support\Branding;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * The centre's logo, from the manager's upload to the URL every surface loads.
 */
final class ProviderLogoTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_the_manager_uploads_a_logo_and_the_url_serves_it(): void
    {
        $provider = $this->makeProvider();
        $supervisor = $this->supervisorFor($provider);

        $this->actingAs(User::query()->findOrFail($supervisor));

        Livewire::test(ClinicAdmin::class, ['provider' => $provider])
            ->set('logo', UploadedFile::fake()->createWithContent('logo.png', $this->tinyPng()))
            ->call('saveLogo')
            ->assertSee(__('app.admin.logo_saved'));

        $row = (array) DB::table('provider_logos')->where('provider_id', $provider)->first();

        $this->assertNotEmpty($row);
        $this->assertSame(64, strlen((string) $row['checksum']));

        $url = Branding::logoUrl($provider);
        $this->assertStringContainsString('/providers/'.$provider.'/logo?v=', $url);

        $response = $this->get('/api/v1/providers/'.$provider.'/logo');
        $response->assertOk();
        $this->assertSame('image/png', $response->headers->get('Content-Type'));
    }

    public function test_a_centre_with_no_logo_shows_nothing(): void
    {
        $provider = $this->makeProvider();

        // Nothing ships with the app any more: a centre without an upload shows
        // no logo at all, so no screen can put a picture there that it did not choose.
        $this->assertNull(Branding::logoUrl($provider));
    }

    /** A real one-pixel PNG, so the upload passes the `image` rule without GD. */
    private function tinyPng(): string
    {
        return (string) base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==',
            true,
        );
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
