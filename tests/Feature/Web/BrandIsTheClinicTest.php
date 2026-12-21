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
 * The centre names itself: its own logo and its own name, and nothing the code decided.
 *
 * A centre that has uploaded neither still gets a working sidebar, with no stand-in text
 * and no stand-in picture standing where its identity should be.
 */
final class BrandIsTheClinicTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_a_clinic_with_no_logo_and_no_name_gets_a_clean_sidebar(): void
    {
        $provider = $this->makeProvider();
        $user = $this->supervisor($provider);

        // The column is not nullable: a centre with no name yet carries an empty one.
        DB::table('providers')->where('id', $provider)->update(['display_name' => '']);

        $this->actingAs(User::query()->findOrFail($user));

        $response = $this->get('/app')->assertOk();

        $response->assertSee('data-nav-collapse', false);
        $response->assertDontSee('إتقان');
        $response->assertDontSee('brand-name', false);
    }

    private function supervisor(string $providerId): string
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
