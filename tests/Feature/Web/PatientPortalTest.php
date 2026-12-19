<?php

declare(strict_types=1);

namespace Tests\Feature\Web;

use App\Livewire\Patient\PatientAppointments;
use App\Livewire\Patient\PatientBook;
use App\Livewire\Patient\PatientLogin;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * The patient's portal end to end: a code signs them in, a booking goes through the
 * same service the desk uses, the visit shows in their own list, and the cancellation
 * is refused inside the six-hour window.
 */
final class PatientPortalTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_a_patient_signs_in_with_the_code_they_were_sent(): void
    {
        $component = Livewire::test(PatientLogin::class)
            ->set('phone', '01001234567')
            ->call('send')
            ->assertSet('codeSent', true);

        $code = (string) $component->get('devCode');

        $component->set('code', $code)
            ->call('verify')
            ->assertRedirect(route('patient.appointments'));

        $this->assertAuthenticated();
        $this->assertSame(1, DB::table('patients')->where('phone', '+201001234567')->count());
    }

    public function test_a_wrong_code_keeps_the_patient_out(): void
    {
        Livewire::test(PatientLogin::class)
            ->set('phone', '01001234567')
            ->call('send')
            ->set('code', '0000')
            ->call('verify')
            ->assertSet('refusal', __('app.patient.code_invalid'));

        $this->assertGuest();
    }

    public function test_a_patient_books_a_time_and_sees_it_in_their_own_list(): void
    {
        $context = $this->context();

        Livewire::test(PatientBook::class)
            ->call('selectOffering', $context['offering'])
            ->call('chooseSlot', $context['slot'])
            ->set('patientName', 'محمود رمضان')
            ->set('patientPhone', '01001234567')
            ->call('book')
            ->assertSee(__('app.booking.booked'));

        $appointment = (array) DB::table('appointments')->where('slot_id', $context['slot'])->first();

        $this->assertSame($context['patient'], (string) $appointment['patient_id']);
        $this->assertSame('محمود رمضان', (string) DB::table('patients')->where('id', $context['patient'])->value('display_name'));

        Livewire::test(PatientAppointments::class)
            ->assertSee((string) $appointment['booking_reference'])
            ->call('select', (string) $appointment['id'])
            ->assertSee(__('app.patient.visit_details'));
    }

    public function test_a_visit_beyond_the_window_cancels_from_the_portal(): void
    {
        $context = $this->context();
        $appointment = $this->book($context);

        Livewire::test(PatientAppointments::class)
            ->call('cancel', $appointment)
            ->assertSet('notice', __('app.patient.cancelled'));

        $this->assertSame('cancelled_by_patient', (string) DB::table('appointments')->where('id', $appointment)->value('status'));
    }

    public function test_a_visit_inside_six_hours_cannot_be_cancelled_from_the_portal(): void
    {
        $context = $this->context();
        $appointment = $this->book($context);

        DB::table('appointments')->where('id', $appointment)->update([
            'starts_at' => CarbonImmutable::now('UTC')->addHours(3)->toDateTimeString(),
            'ends_at' => CarbonImmutable::now('UTC')->addHours(3)->addMinutes(30)->toDateTimeString(),
        ]);

        Livewire::test(PatientAppointments::class)
            ->call('cancel', $appointment)
            ->assertSet('refusal', __('app.patient.refusals.cancellation_window_closed'));

        $this->assertSame('confirmed', (string) DB::table('appointments')->where('id', $appointment)->value('status'));
    }

    /** @param array<string, mixed> $context */
    private function book(array $context): string
    {
        Livewire::test(PatientBook::class)
            ->call('selectOffering', $context['offering'])
            ->call('chooseSlot', $context['slot'])
            ->set('patientName', 'محمود رمضان')
            ->set('patientPhone', '01001234567')
            ->call('book')
            ->assertSee(__('app.booking.booked'));

        return (string) DB::table('appointments')->where('slot_id', $context['slot'])->value('id');
    }

    /** @return array<string, mixed> */
    private function context(): array
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $service = $this->makeService($provider);
        $doctor = $this->makeDoctorProfile();
        $offering = $this->makeOffering($provider, $branch, $doctor, $service);
        $this->makeSchedule($provider, $offering, 1);

        $start = CarbonImmutable::now('Africa/Cairo')->addDays(3)->startOfDay()->addHours(9);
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
        ];
    }
}
