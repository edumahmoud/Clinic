<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use App\Services\TreatmentPlans;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * A plan is about a patient this centre is treating.
 *
 * Nothing used to check that: a plan, and the obligation it carries, could be opened for
 * a patient who had never walked in, and the charge would surface as debt in their app
 * and as revenue in the centre's numbers.
 */
final class PlanPatientRelationshipTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_a_plan_is_not_opened_for_a_patient_with_no_visit_here(): void
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $doctor = $this->makeDoctorProfile();
        $this->makeAffiliation($provider, $doctor, $branch);
        $stranger = $this->makePatient();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('patient_not_treated_here');

        app(TreatmentPlans::class)->open($provider, $stranger, $doctor, $branch, $this->makeUser());
    }

    public function test_a_cancelled_visit_is_not_a_relationship(): void
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $doctor = $this->makeDoctorProfile();
        $this->makeAffiliation($provider, $doctor, $branch);
        $service = $this->makeService($provider);
        $offering = $this->makeOffering($provider, $branch, $doctor, $service);
        $slot = $this->makeSlot($provider, $branch, $offering, 1, '2027-04-01 09:00:00');
        $patient = $this->makePatient();
        $appointment = $this->makeAppointment($provider, $branch, $offering, $doctor, $patient, $slot, '2027-04-01 09:00:00');

        DB::table('appointments')->where('id', $appointment)->update(['status' => 'cancelled_by_patient']);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('patient_not_treated_here');

        app(TreatmentPlans::class)->open($provider, $patient, $doctor, $branch, $this->makeUser());
    }

    public function test_a_patient_with_a_visit_here_gets_a_plan(): void
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $doctor = $this->makeDoctorProfile();
        $this->makeAffiliation($provider, $doctor, $branch);
        $service = $this->makeService($provider);
        $offering = $this->makeOffering($provider, $branch, $doctor, $service);
        $slot = $this->makeSlot($provider, $branch, $offering, 1, '2027-04-02 09:00:00');
        $patient = $this->makePatient();
        $this->makeAppointment($provider, $branch, $offering, $doctor, $patient, $slot, '2027-04-02 09:00:00');

        $plan = app(TreatmentPlans::class)->open($provider, $patient, $doctor, $branch, $this->makeUser());

        $this->assertNotSame('', $plan);
    }
}
