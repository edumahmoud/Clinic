<?php

declare(strict_types=1);

namespace Tests\Feature\Web;

use App\Livewire\DoctorPanel;
use App\Livewire\MedicalRecordScreen;
use App\Models\User;
use App\Support\FeatureGate;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * The doctor's own screens: their appointments, and the note of one visit.
 *
 * The list is filtered by the profile that belongs to the signed-in account, so another
 * doctor's patients never appear; the note is read and written through the medical
 * record service, so the clinical capability, the authorship rule and the G-05 gate are
 * the same ones the API applies.
 */
final class DoctorPanelTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_a_doctor_sees_only_their_own_appointments(): void
    {
        $context = $this->context();
        $otherDoctor = $this->makeDoctorProfile();
        $this->makeAffiliation($context['provider'], $otherDoctor);
        $this->makeAppointment(
            $context['provider'],
            $context['branch'],
            $context['offering'],
            $otherDoctor,
            $context['other_patient'],
            null,
            $this->todayAt(14),
            $this->todayAt(14, 30),
        );

        Livewire::test(DoctorPanel::class, ['provider' => $context['provider']])
            ->assertOk()
            ->assertSee($context['reference'])
            ->assertDontSee($context['other_reference']);
    }

    public function test_a_second_save_appends_a_correction_instead_of_refusing(): void
    {
        $context = $this->context();

        $screen = Livewire::test(MedicalRecordScreen::class, ['provider' => $context['provider'], 'appointment' => $context['appointment']])
            ->set('diagnosis', 'Acute pharyngitis')
            ->call('save')
            ->assertSee(__('app.record.saved'));

        // The same screen, once the note exists, offers a correction rather than a refusal.
        $screen->set('diagnosis', 'Acute tonsillitis')
            ->call('save')
            ->assertSee(__('app.record.corrected'));

        $rows = DB::table('medical_records')->where('appointment_id', $context['appointment'])->orderBy('created_at')->get();

        $this->assertSame(2, $rows->count());
        $this->assertNull($rows[0]->corrects_record_id);
        $this->assertSame($rows[0]->id, $rows[1]->corrects_record_id);
        $this->assertSame('Acute pharyngitis', $rows[0]->diagnosis);
    }

    public function test_the_doctor_list_leaves_out_a_cancelled_visit(): void
    {
        $context = $this->context();

        DB::table('appointments')->where('id', $context['appointment'])->update(['status' => 'cancelled_by_patient']);

        Livewire::test(DoctorPanel::class, ['provider' => $context['provider']])
            ->assertOk()
            ->assertDontSee($context['reference']);
    }

    public function test_a_doctor_writes_the_note_of_their_own_visit(): void
    {
        $context = $this->context();

        Livewire::test(MedicalRecordScreen::class, ['provider' => $context['provider'], 'appointment' => $context['appointment']])
            ->set('diagnosis', 'Acute pharyngitis')
            ->set('notes', 'Rest and fluids; review in a week.')
            ->call('save')
            ->assertSee(__('app.record.saved'));

        $this->assertSame(1, DB::table('medical_records')->where('appointment_id', $context['appointment'])->count());

        // Two reads are recorded: opening the screen, and the reload after the write.
        $this->assertSame(2, DB::table('medical_record_access_log')->where('appointment_id', $context['appointment'])->count());
    }

    public function test_another_doctor_cannot_even_open_another_doctors_visit(): void
    {
        $context = $this->context();
        $intruder = $this->makeUser();
        $intruderDoctor = $this->makeDoctorProfile($intruder);
        $this->makeAffiliation($context['provider'], $intruderDoctor);
        $membership = $this->makeMembership($context['provider'], $intruder);
        $this->grant($context['provider'], $membership, 'clinical');
        $this->actingAs(User::query()->findOrFail($intruder));

        // A capability is not a key to a visit: the note belongs to the visit's doctor and
        // its patient, so this screen answers as it would for a visit that does not exist.
        Livewire::test(MedicalRecordScreen::class, ['provider' => $context['provider'], 'appointment' => $context['appointment']])
            ->assertNotFound();

        $this->assertSame(0, DB::table('medical_records')->count());
    }

    public function test_the_closed_gate_refuses_the_write_the_same_way_it_refuses_the_api(): void
    {
        $context = $this->context();
        Config::set('gates.G-05.enabled', false);

        Livewire::test(MedicalRecordScreen::class, ['provider' => $context['provider'], 'appointment' => $context['appointment']])
            ->set('diagnosis', 'Anything')
            ->call('save')
            ->assertSee(FeatureGate::message('G-05'));

        $this->assertSame(0, DB::table('medical_records')->count());
    }

    private function todayAt(int $hour, int $minute = 0): string
    {
        return CarbonImmutable::now('Africa/Cairo')->startOfDay()->setTime($hour, $minute)->utc()->toDateTimeString();
    }

    private function grant(string $providerId, string $membershipId, string $capability): void
    {
        DB::table('provider_capability_assignments')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $providerId,
            'membership_id' => $membershipId,
            'capability' => $capability,
            'status' => 'active',
            'starts_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * @return array<string, string>
     */
    public function test_a_visit_note_is_a_404_for_anyone_the_visit_is_not_theirs(): void
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $service = $this->makeService($provider);
        $doctor = $this->makeDoctorProfile($this->makeUser());
        $offering = $this->makeOffering($provider, $branch, $doctor, $service);
        $appointment = $this->makeAppointment(
            $provider,
            $branch,
            $offering,
            $doctor,
            $this->makePatient(),
            null,
            $this->todayAt(11),
            $this->todayAt(11, 30),
        );

        // A signed-in account with no part in this visit - no membership, not the
        // patient, not the doctor - learns nothing about it, not even that it exists.
        $this->actingAs(User::query()->findOrFail($this->makeUser()));

        $this->get(route('doctor.record', ['provider' => $provider, 'appointment' => $appointment]))
            ->assertNotFound();
    }

    private function context(): array
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $service = $this->makeService($provider);
        $doctorUser = $this->makeUser();
        $doctor = $this->makeDoctorProfile($doctorUser);
        $offering = $this->makeOffering($provider, $branch, $doctor, $service);
        $membership = $this->makeMembership($provider, $doctorUser);
        $this->grant($provider, $membership, 'clinical');

        $patient = $this->makePatient();
        $otherPatient = $this->makePatient();

        $appointment = $this->makeAppointment(
            $provider,
            $branch,
            $offering,
            $doctor,
            $patient,
            null,
            $this->todayAt(9),
            $this->todayAt(9, 30),
        );

        $otherAppointment = $this->makeAppointment(
            $provider,
            $branch,
            $offering,
            $this->makeDoctorProfile(),
            $otherPatient,
            null,
            $this->todayAt(10),
            $this->todayAt(10, 30),
        );

        $this->actingAs(User::query()->findOrFail($doctorUser));

        return [
            'provider' => $provider,
            'branch' => $branch,
            'offering' => $offering,
            'appointment' => $appointment,
            'other_patient' => $otherPatient,
            'reference' => (string) DB::table('appointments')->where('id', $appointment)->value('booking_reference'),
            'other_reference' => (string) DB::table('appointments')->where('id', $otherAppointment)->value('booking_reference'),
        ];
    }
}
