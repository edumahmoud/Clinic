<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Pricing\Offers;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * One offer per price, the biggest one, and only inside its window.
 */
final class PriceOffersTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function offer(string $providerId, array $overrides = []): string
    {
        $id = (string) Str::uuid();

        DB::table('price_offers')->insert(array_merge([
            'id' => $id,
            'provider_id' => $providerId,
            'name' => 'خصم ٢٠٪',
            'kind' => 'percent',
            'percent_off' => 20,
            'amount_off_minor' => null,
            'scope' => 'all',
            'starts_at' => CarbonImmutable::now('UTC')->subDay()->toDateTimeString(),
            'ends_at' => CarbonImmutable::now('UTC')->addMonth()->toDateTimeString(),
            'used_count' => 0,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));

        return $id;
    }

    public function test_a_percentage_offer_takes_its_share_of_the_price(): void
    {
        $provider = $this->makeProvider();
        $id = $this->offer($provider);

        $best = app(Offers::class)->best($provider, 25000);

        $this->assertNotNull($best);
        $this->assertSame($id, $best['id']);
        $this->assertSame(5000, $best['discount_minor']);
        $this->assertSame(20000, $best['final_minor']);
    }

    public function test_two_offers_never_stack_and_the_bigger_one_wins(): void
    {
        $provider = $this->makeProvider();
        $this->offer($provider, ['name' => 'خصم ١٠٪', 'percent_off' => 10]);
        $bigger = $this->offer($provider, ['name' => 'خصم ٥٠ جنيه', 'kind' => 'amount', 'percent_off' => null, 'amount_off_minor' => 5000]);

        $best = app(Offers::class)->best($provider, 25000);

        $this->assertSame($bigger, $best['id']);
        $this->assertSame(5000, $best['discount_minor']);
        $this->assertSame(20000, $best['final_minor']);
    }

    public function test_a_paused_or_expired_offer_is_not_applied(): void
    {
        $provider = $this->makeProvider();
        $this->offer($provider, ['status' => 'paused']);
        $this->offer($provider, [
            'name' => 'قديم',
            'starts_at' => CarbonImmutable::now('UTC')->subMonths(3)->toDateTimeString(),
            'ends_at' => CarbonImmutable::now('UTC')->subMonths(2)->toDateTimeString(),
        ]);

        $this->assertNull(app(Offers::class)->best($provider, 25000));
    }

    public function test_a_discount_never_makes_a_visit_free(): void
    {
        $provider = $this->makeProvider();
        $this->offer($provider, ['kind' => 'amount', 'percent_off' => null, 'amount_off_minor' => 100000]);

        $best = app(Offers::class)->best($provider, 25000);

        $this->assertSame(24999, $best['discount_minor']);
        $this->assertSame(1, $best['final_minor']);
    }
}
