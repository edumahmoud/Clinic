<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Livewire\OffersScreen;
use Carbon\CarbonImmutable;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * The manager's offers screen: a supervisor makes one, everyone else is refused.
 */
final class OffersScreenTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    private function supervisor(string $providerId): string
    {
        $userId = $this->makeUser();
        $membership = $this->makeMembership($providerId, $userId);

        DB::table('provider_role_assignments')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $providerId,
            'membership_id' => $membership,
            'role' => 'provider_supervisor',
            'status' => 'active',
            'starts_at' => now(),
        ]);

        return $userId;
    }

    public function test_a_supervisor_creates_an_offer_and_it_is_logged(): void
    {
        $provider = $this->makeProvider();
        $userId = $this->supervisor($provider);

        $this->actingAs(User::query()->findOrFail($userId));

        Livewire::test(OffersScreen::class)
            ->set('name', 'خصم ٢٠٪')
            ->set('kind', 'percent')
            ->set('percent', '20')
            ->set('scope', 'all')
            ->set('startsAt', '2027-01-01')
            ->set('endsAt', '2027-01-31')
            ->call('create')
            ->assertOk();

        $offer = DB::table('price_offers')->where('provider_id', $provider)->first();

        $this->assertNotNull($offer);
        $this->assertSame(20, (int) $offer->percent_off);
        $this->assertSame('active', (string) $offer->status);

        $this->assertSame(1, DB::table('provider_audit_log')
            ->where('provider_id', $provider)
            ->where('action', 'pricing.offer_created')
            ->count());
    }

    public function test_pausing_an_offer_leaves_the_past_alone(): void
    {
        $provider = $this->makeProvider();
        $userId = $this->supervisor($provider);
        $this->actingAs(User::query()->findOrFail($userId));

        Livewire::test(OffersScreen::class)
            ->set('name', 'عرض')
            ->set('kind', 'amount')
            ->set('amount', '50')
            ->set('startsAt', '2027-01-01')
            ->set('endsAt', '2027-02-01')
            ->call('create');

        $offer = DB::table('price_offers')->where('provider_id', $provider)->first();

        Livewire::test(OffersScreen::class)->call('toggle', (string) $offer->id);

        $this->assertSame('paused', (string) DB::table('price_offers')->where('id', $offer->id)->value('status'));
    }

    public function test_the_dates_are_typed_day_first_and_stored_as_dates(): void
    {
        $provider = $this->makeProvider();
        $userId = $this->supervisor($provider);

        $this->actingAs(User::query()->findOrFail($userId));

        Livewire::test(OffersScreen::class)
            ->set('name', 'عرض اليوم الأول')
            ->set('kind', 'percent')
            ->set('percent', '15')
            ->set('scope', 'all')
            ->set('startsOn', '15/03/2027')
            ->set('endsOn', '31/03/2027')
            ->call('create')
            ->assertHasNoErrors();

        $offer = DB::table('price_offers')->where('provider_id', $provider)->first();

        $this->assertNotNull($offer);
        $this->assertSame('2027-03-15', CarbonImmutable::parse((string) $offer->starts_at, 'UTC')->setTimezone('Africa/Cairo')->toDateString());
        $this->assertSame('2027-03-31', CarbonImmutable::parse((string) $offer->ends_at, 'UTC')->setTimezone('Africa/Cairo')->toDateString());
    }

    public function test_a_date_that_is_not_a_date_is_refused_where_it_is_typed(): void
    {
        $provider = $this->makeProvider();
        $userId = $this->supervisor($provider);

        $this->actingAs(User::query()->findOrFail($userId));

        Livewire::test(OffersScreen::class)
            ->set('name', 'عرض')
            ->set('kind', 'percent')
            ->set('percent', '10')
            ->set('scope', 'all')
            ->set('startsOn', '32/13/2027')
            ->assertHasErrors('startsOn');
    }

    public function test_a_member_without_the_role_is_refused(): void
    {
        $provider = $this->makeProvider();
        $userId = $this->makeUser();
        $this->makeMembership($provider, $userId);

        $this->actingAs(User::query()->findOrFail($userId));

        $this->get('/app/offers')->assertForbidden();
    }
}
