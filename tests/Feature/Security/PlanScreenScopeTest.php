<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use App\Livewire\TreatmentPlanScreen;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * A doctor profile is not a key to every centre.
 *
 * The plan screen asked only whether the user had a doctor profile, then read the patient
 * by id: a doctor of one clinic could open another clinic's patient, read the name and
 * the phone, and flip an item of a plan they never wrote.
 */
final class PlanScreenScopeTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_a_doctor_of_another_centre_cannot_open_the_plan_screen(): void
    {
        // A centre with a doctor, a branch and a patient of its own.
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $doctorUser = $this->makeUser();
        $doctor = $this->makeDoctorProfile($doctorUser);
        $service = $this->makeService($provider);
        $offering = $this->makeOffering($provider, $branch, $doctor, $service);
        $slot = $this->makeSlot($provider, $branch, $offering, 1, '2027-03-01 09:00:00');
        $patient = $this->makePatient();
        $this->makeAppointment($provider, $branch, $offering, $doctor, $patient, $slot, '2027-03-01 09:00:00');

        // A different centre, and the first doctor has nothing to do with it.
        $other = $this->makeProvider();
        $otherBranch = $this->makeBranch($other, 'OTHER');
        $otherService = $this->makeService($other, 'OTHER');
        $otherDoctor = $this->makeDoctorProfile();
        $otherOffering = $this->makeOffering($other, $otherBranch, $otherDoctor, $otherService);
        $otherSlot = $this->makeSlot($other, $otherBranch, $otherOffering, 1, '2027-03-01 11:00:00');
        $otherPatient = $this->makePatient();
        $this->makeAppointment($other, $otherBranch, $otherOffering, $otherDoctor, $otherPatient, $otherSlot, '2027-03-01 11:00:00');

        $this->actingAs(User::query()->findOrFail($doctorUser));

        // Their own patient opens.
        Livewire::test(TreatmentPlanScreen::class, ['provider' => $provider, 'patient' => $patient])->assertOk();

        // Another centre's patient does not, even with the id in hand.
        Livewire::test(TreatmentPlanScreen::class, ['provider' => $other, 'patient' => $otherPatient])
            ->assertForbidden();
    }
}
