<?php

declare(strict_types=1);

namespace Tests\Feature\Web;

use App\Livewire\ReceptionBooking;
use App\Models\User;
use App\Scheduling\Availability;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * The front desk books for the patient standing at the counter.
 *
 * The patient never opens the web, so this screen is the web's only booking door. It
 * books through BookingService, which means a desk booking and an app booking are the
 * same booking, and the times it offers are the ones the app is offered: available, or
 * taken and grey. A time outside the doctor's week is not drawn at all.
 */
final class DeskBookingTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_the_desk_books_a_visit_for_a_patient_at_the_counter(): void
    {
        $context = $this->context();

        Livewire::test(ReceptionBooking::class, ['provider' => $context['provider'], 'branch' => $context['branch']])
            ->set('search', $context['patient_name'])
            ->call('searchPatients')
            ->assertSee($context['patient_name'])
            ->call('choosePatient', $context['patient'])
            ->assertSee(__('app.desk_booking.chosen'))
            ->call('chooseOffering', $context['offering'])
            ->call('selectSlot', $context['slot'])
            ->call('book')
            ->assertSee(__('app.booking.booked'));

        $appointment = (array) DB::table('appointments')->where('slot_id', $context['slot'])->first();

        $this->assertNotEmpty($appointment);
        $this->assertSame('confirmed', (string) $appointment['status']);
        $this->assertSame($context['patient'], (string) $appointment['patient_id']);

        // The app is offered the same answer: the time it just lost is booked.
        $this->assertSame(Availability::STATE_BOOKED, $this->stateOf($context, $context['slot']));
    }

    public function test_a_time_the_app_takes_goes_grey_and_drops_the_desk_pick(): void
    {
        $context = $this->context();

        $screen = Livewire::test(ReceptionBooking::class, ['provider' => $context['provider'], 'branch' => $context['branch']])
            ->call('chooseOffering', $context['offering'])
            ->call('selectSlot', $context['slot'])
            ->assertSet('selectedSlot', $context['slot']);

        // The patient books the same hour from the app while the desk is still on the screen.
        $this->makeAppointment(
            $context['provider'],
            $context['branch'],
            $context['offering'],
            $context['doctor'],
            $context['patient'],
            $context['slot'],
            $context['slot_starts_at'],
            $context['slot_ends_at'],
        );

        $screen->call('refreshTimes')
            ->assertSet('selectedSlot', null)
            ->assertSee(__('app.desk_booking.taken'))
            ->assertSee(__('app.booking.state_booked'))
            ->assertSeeHtml('chip-slot is-booked')
            ->assertDontSeeHtml("selectSlot('".$context['slot']."')");
    }

    public function test_the_screen_repolls_so_a_booking_made_elsewhere_lands_without_a_reload(): void
    {
        $context = $this->context();

        $screen = Livewire::test(ReceptionBooking::class, ['provider' => $context['provider'], 'branch' => $context['branch']])
            ->call('chooseOffering', $context['offering'])
            ->assertSeeHtml("selectSlot('".$context['slot']."')");

        // The desk does not press anything: the screen refreshes itself.
        $screen->assertSeeHtml('wire:poll.15s="refreshTimes"');

        $this->makeAppointment(
            $context['provider'],
            $context['branch'],
            $context['offering'],
            $context['doctor'],
            $context['patient'],
            $context['slot'],
            $context['slot_starts_at'],
            $context['slot_ends_at'],
        );

        $screen->call('refreshTimes')
            ->assertDontSeeHtml("selectSlot('".$context['slot']."')")
            ->assertSeeHtml('chip-slot is-booked');
    }

    /**
     * What the app is told about one slot.
     *
     * @param  array<string, string>  $context
     */
    private function stateOf(array $context, string $slot): ?string
    {
        $from = CarbonImmutable::now('Africa/Cairo')->startOfDay()->utc();
        $to = CarbonImmutable::now('Africa/Cairo')->addDays(7)->endOfDay()->utc();

        $times = app(Availability::class)->timesFor($context['provider'], $context['offering'], $from, $to);

        foreach ($times as $time) {
            if ($time['id'] === $slot) {
                return $time['state'];
            }
        }

        return null;
    }

    public function test_a_member_without_the_desk_capability_cannot_open_it(): void
    {
        $context = $this->context();
        $outsider = $this->makeUser();
        $this->makeMembership($context['provider'], $outsider);
        $this->actingAs(User::query()->findOrFail($outsider));

        $this->get(route('desk.booking', ['provider' => $context['provider'], 'branch' => $context['branch']]))->assertForbidden();
    }

    public function test_a_taken_time_is_grey_and_never_selectable(): void
    {
        $context = $this->context();

        // Someone booked this hour already.
        $this->makeAppointment(
            $context['provider'],
            $context['branch'],
            $context['offering'],
            $context['doctor'],
            $context['patient'],
            $context['slot'],
            $context['slot_starts_at'],
            $context['slot_ends_at'],
        );

        Livewire::test(ReceptionBooking::class, ['provider' => $context['provider'], 'branch' => $context['branch']])
            ->call('chooseOffering', $context['offering'])
            ->assertSeeHtml('chip-slot is-booked')
            ->assertSee(__('app.booking.state_booked'))
            ->assertDontSeeHtml("selectSlot('".$context['slot']."')");
    }

    public function test_a_time_outside_the_doctors_week_is_not_on_the_page(): void
    {
        $context = $this->context();

        $outside = $this->makeSlot(
            $context['provider'],
            $context['branch'],
            $context['offering'],
            1,
            CarbonImmutable::now('Africa/Cairo')->addDays(2)->setTime(20, 0)->utc()->toDateTimeString()
        );

        Livewire::test(ReceptionBooking::class, ['provider' => $context['provider'], 'branch' => $context['branch']])
            ->call('chooseOffering', $context['offering'])
            ->assertDontSeeHtml("selectSlot('".$outside."')")
            ->assertDontSee(__('app.booking.reasons.outside_schedule'));
    }

    public function test_booking_without_a_patient_or_a_time_says_what_is_missing(): void
    {
        $context = $this->context();

        Livewire::test(ReceptionBooking::class, ['provider' => $context['provider'], 'branch' => $context['branch']])
            ->call('book')
            ->assertSee(__('app.booking.pick_patient_and_time'));

        // The patient's earlier visit is the only row: nothing was booked now.
        $this->assertSame(1, DB::table('appointments')->count());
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

        // The doctor works 08:00-17:00 every day.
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

        $patient = $this->makePatient();
        $patientName = (string) DB::table('patients')->where('id', $patient)->value('display_name');

        // A patient belongs to the centre through a visit it already holds there.
        $this->makeAppointment(
            $provider,
            $branch,
            $offering,
            $doctor,
            $patient,
            null,
            CarbonImmutable::now('Africa/Cairo')->subDays(3)->utc()->toDateTimeString(),
            CarbonImmutable::now('Africa/Cairo')->subDays(3)->addMinutes(30)->utc()->toDateTimeString(),
        );

        $desk = $this->makeUser();
        $membership = $this->makeMembership($provider, $desk);
        $this->makeCapabilityGrant($provider, $membership, 'operations');
        $this->actingAs(User::query()->findOrFail($desk));

        return [
            'provider' => $provider,
            'branch' => $branch,
            'doctor' => $doctor,
            'offering' => $offering,
            'slot' => $slot,
            'slot_starts_at' => $start->utc()->toDateTimeString(),
            'slot_ends_at' => $start->addMinutes(30)->utc()->toDateTimeString(),
            'patient' => $patient,
            'patient_name' => $patientName,
        ];
    }
}
