<?php

declare(strict_types=1);

namespace Tests\Feature\Web;

use App\Livewire\BookingPage;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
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
            ->assertSee($context['service_ar'])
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

    public function test_a_booked_time_stays_on_the_page_darkened_and_cannot_be_chosen(): void
    {
        $context = $this->context();

        Livewire::test(BookingPage::class, ['provider' => $context['provider']])
            ->call('selectOffering', $context['offering'])
            ->assertSeeHtml('chip-slot')
            ->assertDontSeeHtml('is-booked')
            ->call('selectSlot', $context['slot'])
            ->assertSeeHtml('chip-slot is-on')
            ->call('book')
            ->assertSee(__('app.booking.booked'));

        // The next patient sees the hour still on the page, dark and labelled, so the
        // day reads as full instead of as empty.
        $otherUser = $this->makeUser();
        $this->makePatient($otherUser);
        $this->actingAs(User::query()->findOrFail($otherUser));

        Livewire::test(BookingPage::class, ['provider' => $context['provider']])
            ->call('selectOffering', $context['offering'])
            ->assertSeeHtml('chip-slot is-booked')
            ->assertSee(__('app.booking.state_booked'))
            ->assertDontSeeHtml('wire:click="selectSlot(\''.$context['slot'].'\')"');
    }

    public function test_a_time_outside_the_doctors_week_is_not_on_the_page_at_all(): void
    {
        $context = $this->context();

        // A row for an hour the published week does not cover. The API answers it with
        // its state; the picker does not draw it - a time the doctor does not work is
        // not a greyed choice, it is not a time.
        // The same day as the free slot, at an hour the published week does not cover.
        $outside = $this->makeSlot(
            $context['provider'],
            $context['branch'],
            $context['offering'],
            1,
            CarbonImmutable::now('Africa/Cairo')->addDays(2)->setTime(20, 0)->utc()->toDateTimeString()
        );

        Livewire::test(BookingPage::class, ['provider' => $context['provider']])
            ->call('selectOffering', $context['offering'])
            ->assertDontSeeHtml('is-off')
            ->assertDontSee(__('app.booking.reasons.outside_schedule'))
            ->assertDontSeeHtml('wire:click="selectSlot(\''.$outside.'\')"');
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
        $schedule = $this->makeSchedule($provider, $offering, 1);

        // The doctor works 08:00-17:00 every day: a slot outside that is not a time the
        // doctor works, and the picker must say so rather than offer it.
        foreach (range(0, 6) as $weekday) {
            DB::table('doctor_schedule_rules')->insert([
                'id' => (string) Str::uuid(),
                'provider_id' => $provider,
                'schedule_id' => $schedule,
                'weekday' => $weekday,
                'local_start' => '08:00:00',
                'local_end' => '17:00:00',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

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
            'service_ar' => (string) DB::table('provider_services')->where('id', $service)->value('name_ar'),
        ];
    }
}
