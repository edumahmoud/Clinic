<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * Where the patient is going, on the card and on the details screen.
 *
 * A visit that names the doctor and the service but not the branch leaves the patient
 * to remember which centre they booked, and the address is the only field they can act
 * on when the day comes.
 */
final class PatientAppointmentPlaceTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_the_card_and_the_details_name_the_branch_and_its_address(): void
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        DB::table('branches')->where('id', $branch)->update([
            'name' => 'مركز طامية',
            'address_line' => 'أعلى محلات باتا، طامية، الفيوم',
            'city' => 'الفيوم',
        ]);

        $doctor = $this->makeDoctorProfile();
        $offering = $this->makeOffering($provider, $branch, $doctor, $this->makeService($provider));
        $slot = $this->makeSlot($provider, $branch, $offering, 1, '2027-05-04 09:00:00');
        $this->makeSchedule($provider, $offering, 1);

        $patient = $this->makePatient();
        $patientUser = $this->makeUser();
        DB::table('patients')->where('id', $patient)->update(['user_id' => $patientUser]);

        $this->authenticate($patientUser);

        $created = $this->postJson('/api/v1/appointments', [
            'slot_id' => $slot,
            'patient_id' => $patient,
        ], ['Idempotency-Key' => 'place-1']);

        $created->assertCreated();
        $id = (string) $created->json('appointment_id');

        $list = $this->getJson('/api/v1/me/appointments');
        $list->assertOk();
        $list->assertJsonPath('data.0.branch_name', 'مركز طامية');
        $list->assertJsonPath('data.0.branch_address', 'أعلى محلات باتا، طامية، الفيوم');
        $list->assertJsonPath('data.0.branch_city', 'الفيوم');

        $details = $this->getJson('/api/v1/me/appointments/'.$id);
        $details->assertOk();
        $details->assertJsonPath('appointment.branch_name', 'مركز طامية');
        $details->assertJsonPath('appointment.branch_address', 'أعلى محلات باتا، طامية، الفيوم');
    }

    private function authenticate(string $userId): void
    {
        $this->app['auth']->forgetGuards();

        $user = User::query()->findOrFail($userId);

        $this->withToken((string) $user->createToken('place-test')->plainTextToken);
    }
}
