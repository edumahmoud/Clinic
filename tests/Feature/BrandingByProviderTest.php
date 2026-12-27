<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * Which centre a phone is asking about.
 *
 * A build belongs to one centre, so it names it: `?provider=<id>` or the `X-Centre-Id`
 * header, and the answer is that centre's own face. Naming a centre that does not exist
 * is a 404 rather than another centre's name, colour and logo on the wrong phone. A
 * request that names no centre keeps the older answer - the one centre this deployment
 * serves - because the builds that shipped before the parameter existed still ask that
 * way.
 */
final class BrandingByProviderTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    private function centre(string $name, string $colour): string
    {
        $id = $this->makeProvider();

        DB::table('providers')->where('id', $id)->update([
            'name_ar' => $name,
            'brand_color' => $colour,
        ]);

        return $id;
    }

    public function test_the_centre_the_build_names_is_the_centre_that_answers(): void
    {
        $first = $this->centre('المركز الأول', '#112233');
        $second = $this->centre('المركز الثاني', '#445566');

        $this->getJson('/api/v1/branding?provider='.$second)
            ->assertOk()
            ->assertJsonPath('provider_id', $second)
            ->assertJsonPath('name_ar', 'المركز الثاني')
            ->assertJsonPath('color', '#445566');

        // The header is the same question asked without a query string.
        $this->getJson('/api/v1/branding', ['X-Centre-Id' => $first])
            ->assertOk()
            ->assertJsonPath('provider_id', $first)
            ->assertJsonPath('name_ar', 'المركز الأول');
    }

    public function test_a_centre_that_does_not_exist_is_a_404_and_not_someone_else(): void
    {
        $this->centre('مركز موجود', '#112233');

        $this->getJson('/api/v1/branding?provider='.Str::uuid())
            ->assertNotFound()
            ->assertJsonPath('reason', 'provider_not_found');
    }

    public function test_a_request_that_names_no_centre_keeps_the_older_answer(): void
    {
        $only = $this->centre('مركز وحيد', '#abcdef');

        $this->getJson('/api/v1/branding')
            ->assertOk()
            ->assertJsonPath('provider_id', $only)
            ->assertJsonPath('color', '#abcdef');
    }
}
