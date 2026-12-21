<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Support\Branding;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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
