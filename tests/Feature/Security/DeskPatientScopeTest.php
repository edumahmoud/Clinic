<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use App\Livewire\ReceptionBooking;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * A patient id is not a passport.
 *
 * The desk books for the patient at the counter, and the counter belongs to one centre.
 * A patient another centre has seen must not be nameable from this screen, whatever id
 * the caller has in hand.
 */
final class DeskPatientScopeTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_the_desk_cannot_choose_a_patient_of_another_centre(): void
    {
        // A patient this centre has seen, and a member of the centre.
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $doctor = $this->makeDoctorProfile();
        $service = $this->makeService($provider);
        $offering = $this->makeOffering($provider, $branch, $doctor, $service);
        $slot = $this->makeSlot($provider, $branch, $offering, 1, '2027-01-04 09:00:00');
        $patient = $this->makePatient();
        $this->makeAppointment($provider, $branch, $offering, $doctor, $patient, $slot, '2027-01-04 09:00:00');

        $member = $this->makeUser();
        $membership = $this->makeMembership($provider, $member);
        $this->makeCapabilityGrant($provider, $membership, 'operations');
        $this->actingAs(User::query()->whereKey($member)->firstOrFail());

        // Another centre's patient, with no visit here.
        $strangerProvider = $this->makeProvider();
        $strangerBranch = $this->makeBranch($strangerProvider, 'OTHER');
        $strangerDoctor = $this->makeDoctorProfile();
        $strangerService = $this->makeService($strangerProvider, 'OTHER');
        $strangerOffering = $this->makeOffering($strangerProvider, $strangerBranch, $strangerDoctor, $strangerService);
        $strangerSlot = $this->makeSlot($strangerProvider, $strangerBranch, $strangerOffering, 1, '2027-01-04 10:00:00');
        $stranger = $this->makePatient();
        $this->makeAppointment($strangerProvider, $strangerBranch, $strangerOffering, $strangerDoctor, $stranger, $strangerSlot, '2027-01-04 10:00:00');

        Livewire::test(ReceptionBooking::class, ['provider' => $provider])
            ->call('choosePatient', $stranger)
            ->assertSet('patientId', null)
            ->assertSet('patientLabel', null);

        // The centre's own patient still books, so the scope did not close the door.
        Livewire::test(ReceptionBooking::class, ['provider' => $provider])
            ->call('choosePatient', $patient)
            ->assertSet('patientId', $patient);
    }
}
