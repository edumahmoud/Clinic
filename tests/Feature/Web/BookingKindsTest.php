<?php

declare(strict_types=1);

namespace Tests\Feature\Web;

use App\Livewire\BookingPage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * The public booking page sells what a patient may ask for directly. A treatment item
 * is opened by a doctor on a plan, so it is absent from the page and an old link to it
 * answers with a sentence instead of a slot list.
 */
final class BookingKindsTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_a_treatment_item_is_not_on_the_public_page(): void
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $doctor = $this->makeDoctorProfile();

        $consultation = $this->service($provider, 'CONSULT', 'كشف', 'direct');
        $filling = $this->service($provider, 'FILLING', 'حشو', 'treatment');

        $this->makeOffering($provider, $branch, $doctor, $consultation);
        $treatmentOffering = $this->makeOffering($provider, $branch, $doctor, $filling);

        Livewire::test(BookingPage::class, ['provider' => $provider])
            ->assertSee('كشف')
            ->assertDontSee('حشو');

        // An old link still opens the page, and answers with the reason.
        Livewire::test(BookingPage::class, ['provider' => $provider])
            ->call('selectOffering', $treatmentOffering)
            ->assertSet('offeringId', null)
            ->assertSee(__('app.booking.treatment_only'));
    }

    public function test_a_follow_up_is_not_sold_on_the_public_page_either(): void
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $doctor = $this->makeDoctorProfile();

        $followUp = $this->service($provider, 'FOLLOWUP', 'متابعة', 'followup');
        $offering = $this->makeOffering($provider, $branch, $doctor, $followUp);

        Livewire::test(BookingPage::class, ['provider' => $provider])
            ->assertDontSee('متابعة')
            ->call('selectOffering', $offering)
            ->assertSet('offeringId', null);
    }

    public function test_a_direct_service_still_opens_its_times(): void
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $doctor = $this->makeDoctorProfile();

        $whitening = $this->service($provider, 'WHITENING', 'تبييض', 'direct');
        $offering = $this->makeOffering($provider, $branch, $doctor, $whitening);
        $this->makeSchedule($provider, $offering, 1);

        Livewire::test(BookingPage::class, ['provider' => $provider])
            ->assertSee('تبييض')
            ->call('selectOffering', $offering)
            ->assertSet('offeringId', $offering)
            ->assertSee(__('app.booking.times'));
    }

    private function service(string $provider, string $code, string $nameAr, string $kind): string
    {
        $id = (string) Str::uuid();

        DB::table('provider_services')->insert([
            'id' => $id,
            'provider_id' => $provider,
            'service_code' => $code,
            'name_ar' => $nameAr,
            'name_en' => $code,
            'default_duration_minutes' => 30,
            'kind' => $kind,
            'status' => 'active',
        ]);

        return $id;
    }
}
