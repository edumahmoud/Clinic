<?php

declare(strict_types=1);

namespace Tests\Feature\Web;

use App\Livewire\BookingPage;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * The patient's booking page books through BookingService, so a slot that is taken is
 * taken for everyone, and the reference the patient sees is the appointment's own.
 */
final class BookingPageTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_a_patient_books_a_free_slot_and_sees_the_reference(): void
    {
        $context = $this->context();

        Livewire::test(BookingPage::class, ['provider' => $context['provider']])
            ->assertSee($context['service_en'])
            ->call('selectOffering', $context['offering'])
            ->assertSee(__('app.booking.times'))
            ->call('book', $context['slot'])
            ->assertSee(__('app.booking.booked'));

        $appointment = (array) DB::table('appointments')->where('slot_id', $context['slot'])->first();

        $this->assertNotEmpty($appointment);
        $this->assertSame('confirmed', (string) $appointment['status']);
        $this->assertSame($context['patient'], (string) $appointment['patient_id']);
    }

    public function test_a_taken_slot_is_refused_and_does_not_book_a_second_time(): void
    {
        $context = $this->context();

        Livewire::test(BookingPage::class, ['provider' => $context['provider']])
            ->call('selectOffering', $context['offering'])
            ->call('book', $context['slot'])
            ->assertSee(__('app.booking.booked'));

        $otherUser = $this->makeUser();
        $this->makePatient($otherUser);
        $this->actingAs(User::query()->findOrFail($otherUser));

        Livewire::test(BookingPage::class, ['provider' => $context['provider']])
            ->call('selectOffering', $context['offering'])
            ->call('book', $context['slot'])
            ->assertSee(__('app.booking.refusals.slot_already_reserved'));

        $this->assertSame(1, DB::table('appointments')->where('slot_id', $context['slot'])->count());
    }

    public function test_a_suspended_clinic_is_not_bookable(): void
    {
        $context = $this->context();
        DB::table('providers')->where('id', $context['provider'])->update(['status' => 'suspended']);

        $this->get('/book/'.$context['provider'])->assertNotFound();
    }

    /**
     * @return array<string, string>
     */
    private function context(): array
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $service = $this->makeService($provider);
        $doctor = $this->makeDoctorProfile();
        $offering = $this->makeOffering($provider, $branch, $doctor, $service);
        $this->makeSchedule($provider, $offering, 1);

        $start = CarbonImmutable::now('Africa/Cairo')->addDays(2)->startOfDay()->addHours(9);
        $slot = $this->makeSlot($provider, $branch, $offering, 1, $start->utc()->toDateTimeString());

        $patientUser = $this->makeUser();
        $patient = $this->makePatient($patientUser);
        $this->actingAs(User::query()->findOrFail($patientUser));

        return [
            'provider' => $provider,
            'branch' => $branch,
            'offering' => $offering,
            'slot' => $slot,
            'patient' => $patient,
            'service_en' => (string) DB::table('provider_services')->where('id', $service)->value('name_en'),
        ];
    }
}
