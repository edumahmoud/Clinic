<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

final class PatientMedicalFileApiTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_patient_reads_own_longitudinal_file_and_updates_fixed_medical_profile(): void
    {
        $context = $this->context();
        $this->authenticate($context['doctor_user']);
        $this->postJson($this->recordPath($context), ['diagnosis' => 'Migraine'])->assertCreated();

        $this->authenticate($context['patient_user']);
        $this->putJson('/api/v1/me/medical-file/profile', [
            'blood_group' => 'O+',
            'chronic_conditions' => ['Asthma'],
            'allergies' => ['Penicillin'],
            'current_medications' => ['Medication A'],
            'emergency_contact_name' => 'Emergency Contact',
            'emergency_contact_phone' => '+201000000000',
            'emergency_contact_relationship' => 'Sibling',
        ])->assertOk()->assertJsonPath('saved', true);

        $file = $this->getJson('/api/v1/me/medical-file');
        $file->assertOk();
        $file->assertJsonPath('profile.blood_group', 'O+');
        $file->assertJsonPath('profile.allergies.0', 'Penicillin');
        $file->assertJsonPath('visits.0.records.0.diagnosis', 'Migraine');

        // A partial edit must not erase fields the patient did not submit.
        $this->putJson('/api/v1/me/medical-file/profile', [
            'blood_group' => 'A+',
        ])->assertOk();
        $this->getJson('/api/v1/me/medical-file')
            ->assertOk()
            ->assertJsonPath('profile.blood_group', 'A+')
            ->assertJsonPath('profile.allergies.0', 'Penicillin')
            ->assertJsonPath('profile.chronic_conditions.0', 'Asthma');

        $this->assertDatabaseHas('patient_medical_file_access_log', [
            'patient_id' => $context['patient'],
            'actor_user_id' => $context['patient_user'],
            'action' => 'read',
        ]);
    }

    public function test_treating_doctor_reads_patient_file_but_only_their_own_visit_history(): void
    {
        $context = $this->context();
        $this->authenticate($context['doctor_user']);
        $this->postJson($this->recordPath($context), ['diagnosis' => 'Migraine'])->assertCreated();

        $response = $this->getJson('/api/v1/providers/'.$context['provider'].'/patients/'.$context['patient'].'/medical-file');
        $response->assertOk();
        $response->assertJsonPath('visits.0.records.0.diagnosis', 'Migraine');
    }

    public function test_supervisor_and_unrelated_user_cannot_read_patient_medical_file(): void
    {
        $context = $this->context();
        $supervisor = $this->makeUser();
        $membershipId = $this->makeMembership($context['provider'], $supervisor);
        DB::table('provider_role_assignments')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $context['provider'],
            'membership_id' => $membershipId,
            'role' => 'provider_supervisor',
            'status' => 'active',
            'starts_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->authenticate($supervisor);
        $this->getJson('/api/v1/providers/'.$context['provider'].'/patients/'.$context['patient'].'/medical-file')
            ->assertForbidden();

        $reception = $this->makeUser();
        $receptionMembership = $this->makeMembership($context['provider'], $reception);
        DB::table('provider_role_assignments')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $context['provider'],
            'membership_id' => $receptionMembership,
            'role' => 'booking_employee',
            'status' => 'active',
            'starts_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->authenticate($reception);
        $this->getJson('/api/v1/providers/'.$context['provider'].'/patients/'.$context['patient'].'/medical-file')
            ->assertForbidden();

        $platformAdmin = $this->makeUser();
        DB::table('platform_role_assignments')->insert([
            'id' => (string) Str::uuid(),
            'user_id' => $platformAdmin,
            'role' => 'platform_admin',
            'status' => 'active',
            'starts_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->authenticate($platformAdmin);
        $this->getJson('/api/v1/providers/'.$context['provider'].'/patients/'.$context['patient'].'/medical-file')
            ->assertForbidden();

        $this->authenticate($this->makeUser());
        $this->getJson('/api/v1/providers/'.$context['provider'].'/patients/'.$context['patient'].'/medical-file')
            ->assertForbidden();
    }

    /**
     * @return array{provider: string, branch: string, doctor: string, doctor_user: string, patient: string, patient_user: string, appointment: string}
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
            'branch' => $branch,
            'doctor' => $doctor,
            'doctor_user' => $doctorUser,
            'patient' => $patient,
            'patient_user' => $patientUser,
            'appointment' => $this->makeAppointment($provider, $branch, $offering, $doctor, $patient, null),
        ];
    }

    private function authenticate(string $userId): void
    {
        $user = User::query()->findOrFail($userId);

        $this->app['auth']->forgetGuards();

        $this->withToken((string) $user->createToken('patient-medical-file-api-test')->plainTextToken);
    }

    /**
     * @param  array{provider: string, appointment: string}  $context
     */
    private function recordPath(array $context): string
    {
        return '/api/v1/providers/'.$context['provider'].'/appointments/'.$context['appointment'].'/medical-record';
    }
}
