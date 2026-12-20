<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Livewire\ClinicAdmin;
use App\Models\User;
use App\Support\Branding;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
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
            ->set('logo', UploadedFile::fake()->image('logo.png', 120, 60))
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

    public function test_a_centre_with_no_logo_gets_the_shipped_one(): void
    {
        $provider = $this->makeProvider();

        $this->assertStringContainsString(Branding::DEFAULT_LOGO, Branding::logoUrl($provider));
    }
}
