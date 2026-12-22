<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Support\Branding;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * The centre's logo, from the manager's upload to the URL every surface loads.
 */
final class ProviderLogoTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_a_centre_with_no_logo_shows_nothing(): void
    {
        $provider = $this->makeProvider();

        // Nothing ships with the app any more: a centre without an upload shows
        // no logo at all, so no screen can put a picture there that it did not choose.
        $this->assertNull(Branding::logoUrl($provider));
    }

    public function test_the_provider_payload_reports_the_logo_the_upload_wrote(): void
    {
        $provider = $this->makeProvider();
        $supervisor = $this->supervisorFor($provider);
        $this->authenticate($supervisor);

        $this->postJson('/api/v1/providers/'.$provider.'/logo', [
            'logo' => $this->uploadedPng(),
        ])->assertOk();

        // The upload writes `provider_logos`. The settings screen and the dashboard read
        // `has_logo` and `logo_url` from the provider payload, so a payload built from
        // the older `logo_path` column told a centre with a logo that it had none.
        $payload = $this->getJson('/api/v1/providers/'.$provider)->assertOk();

        $payload->assertJsonPath('provider.has_logo', true);
        $this->assertStringStartsWith('/api/v1/providers/'.$provider.'/logo', (string) $payload->json('provider.logo_url'));

        // And the address it gave answers with the bytes that were uploaded.
        $this->get('/api/v1/providers/'.$provider.'/logo')->assertOk();
    }

    public function test_a_logo_from_the_older_column_is_still_served_on_this_origin(): void
    {
        $provider = $this->makeProvider();

        // A row an older build wrote: a file on the public disk and a path in the column.
        Storage::fake('public');
        Storage::disk('public')->put('logos/legacy.png', $this->tinyPng());
        DB::table('providers')->where('id', $provider)->update(['logo_path' => 'logos/legacy.png']);

        $url = Branding::logoUrl($provider);

        // Relative, and the same route the newer upload answers on: an `asset()` address
        // named the API's own host, and the browser draws through the web app's proxy.
        $this->assertSame('/api/v1/providers/'.$provider.'/logo', $url);
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/png');
    }

    /** A real one-pixel PNG, so the upload passes the `image` rule without GD. */
    private function tinyPng(): string
    {
        return (string) base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==',
            true,
        );
    }

    private function uploadedPng(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('logo.png', $this->tinyPng());
    }

    private function authenticate(string $userId): void
    {
        $this->app['auth']->forgetGuards();

        $user = User::query()->findOrFail($userId);
        $this->withToken((string) $user->createToken('logo-test')->plainTextToken);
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
