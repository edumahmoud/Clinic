<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * What a visit leaves behind: the lab test, the image, the procedure.
 *
 * The visit's doctor writes them, the patient reads the ones the clinic made visible,
 * and an order on somebody else's visit is not readable at all.
 */
final class MedicalOrderApiTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_the_doctor_orders_a_test_and_the_patient_sees_it(): void
    {
        $context = $this->context();

        $this->authenticate($context['doctor_user']);

        $created = $this->postJson($this->path($context), [
            'type' => 'lab',
            'title' => 'CBC',
            'notes' => 'Fasting sample.',
        ]);

        $created->assertCreated();
        $created->assertJsonPath('type', 'lab');
        $created->assertJsonPath('status', 'requested');
        $created->assertJsonPath('visible_to_patient', true);

        $this->authenticate($context['patient_user']);

        $this->getJson('/api/v1/me/appointments/'.$context['appointment'].'/orders')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'CBC')
            ->assertJsonPath('data.0.ordered_by', 'Fixture User');
    }

    public function test_an_order_the_clinic_hides_stays_out_of_the_patient_list(): void
    {
        $context = $this->context();

        $this->authenticate($context['doctor_user']);

        $this->postJson($this->path($context), [
            'type' => 'imaging',
            'title' => 'MRI — internal note',
            'visible_to_patient' => false,
        ])->assertCreated();

        $this->authenticate($context['patient_user']);

        $this->getJson('/api/v1/me/appointments/'.$context['appointment'].'/orders')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_another_patients_visit_answers_404_or_403(): void
    {
        $context = $this->context();
        $stranger = $this->makeUser();

        $this->authenticate($stranger);

        $this->getJson('/api/v1/me/appointments/'.$context['appointment'].'/orders')
            ->assertForbidden();
    }

    public function test_an_order_needs_a_known_type_and_a_title(): void
    {
        $context = $this->context();

        $this->authenticate($context['doctor_user']);

        $this->postJson($this->path($context), ['type' => 'xray', 'title' => 'Chest'])
            ->assertUnprocessable();

        $this->postJson($this->path($context), ['type' => 'lab', 'title' => '   '])
            ->assertUnprocessable();
    }

    /**
     * @return array<string, string>
     */
    private function context(): array
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $service = $this->makeService($provider);

        $doctorUser = $this->makeUser();
        $doctor = $this->makeDoctorProfile($doctorUser);
        $this->makeMembership($provider, $doctorUser);

        $offering = $this->makeOffering($provider, $branch, $doctor, $service);

        $patientUser = $this->makeUser();
        $patient = $this->makePatient($patientUser);

        return [
            'provider' => $provider,
            'doctor_user' => $doctorUser,
            'patient_user' => $patientUser,
            'appointment' => $this->makeAppointment($provider, $branch, $offering, $doctor, $patient, null),
        ];
    }

    /**
     * @param  array<string, string>  $context
     */
    private function path(array $context): string
    {
        return '/api/v1/providers/'.$context['provider'].'/appointments/'.$context['appointment'].'/orders';
    }

    private function authenticate(string $userId): void
    {
        $this->app['auth']->forgetGuards();

        $user = User::query()->findOrFail($userId);

        $this->withToken((string) $user->createToken('medical-order-api-test')->plainTextToken);
    }
}
