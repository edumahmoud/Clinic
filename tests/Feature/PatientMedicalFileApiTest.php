<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Authorization\ClinicalAccess;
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

        $accountant = $this->makeUser();
        $accountantMembership = $this->makeMembership($context['provider'], $accountant);
        DB::table('provider_role_assignments')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $context['provider'],
            'membership_id' => $accountantMembership,
            'role' => 'accountant',
            'status' => 'active',
            'starts_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->authenticate($accountant);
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

        $unrelated = $this->makeUser();
        $this->authenticate($unrelated);
        $this->getJson('/api/v1/providers/'.$context['provider'].'/patients/'.$context['patient'].'/medical-file')
            ->assertForbidden();

        foreach ([$supervisor, $reception, $accountant, $platformAdmin, $unrelated] as $deniedActor) {
            $this->assertDatabaseHas('patient_medical_file_access_log', [
                'patient_id' => $context['patient'],
                'actor_user_id' => $deniedActor,
                'provider_id' => $context['provider'],
                'action' => 'read',
                'result' => 'denied',
            ]);
        }
    }

    public function test_patient_grants_and_revokes_cross_provider_doctor_access_for_exact_purpose(): void
    {
        config(['gates.G-03.enabled' => true]);
        $context = $this->context();
        $this->authenticate($context['doctor_user']);
        $this->postJson($this->recordPath($context), ['diagnosis' => 'Migraine'])->assertCreated();

        $otherProvider = $this->makeProvider();
        $otherBranch = $this->makeBranch($otherProvider, 'OTHER');
        $otherService = $this->makeService($otherProvider, 'OTHER-CONSULT');
        $otherDoctorUser = $this->makeUser();
        $otherDoctor = $this->makeDoctorProfile($otherDoctorUser);
        $this->makeOffering($otherProvider, $otherBranch, $otherDoctor, $otherService);

        $filePath = '/api/v1/providers/'.$otherProvider.'/patients/'.$context['patient'].'/medical-file';
        $this->authenticate($otherDoctorUser);
        $this->getJson($filePath.'?purpose=continuity_of_care')->assertForbidden();

        DB::table('providers')->where('id', $otherProvider)->update(['public_code' => 'prv12345']);
        $doctorLicense = (string) DB::table('doctor_profiles')->where('id', $otherDoctor)->value('license_number');

        $this->authenticate($context['patient_user']);
        $preview = $this->postJson('/api/v1/me/medical-file/consents/preview', [
            'provider_code' => 'PRV12345',
            'doctor_license' => $doctorLicense,
        ])->assertOk();
        $preview->assertJsonPath('preview.provider_id', $otherProvider);
        $preview->assertJsonPath('preview.doctor_user_id', $otherDoctorUser);

        $grant = $this->postJson('/api/v1/me/medical-file/consents', [
            'provider_id' => (string) $preview->json('preview.provider_id'),
            'doctor_user_id' => (string) $preview->json('preview.doctor_user_id'),
            'purpose' => 'continuity_of_care',
        ])->assertCreated();
        $consentId = (string) $grant->json('consent.id');
        $this->assertDatabaseHas('patient_medical_file_consents', [
            'id' => $consentId,
            'patient_id' => $context['patient'],
            'provider_id' => $otherProvider,
            'doctor_user_id' => $otherDoctorUser,
            'purpose' => 'continuity_of_care',
            'revoked_at' => null,
        ]);
        $this->assertTrue(app(ClinicalAccess::class)->hasActiveCrossProviderConsent(
            $otherProvider,
            $context['patient'],
            $otherDoctorUser,
            'continuity_of_care',
        ));

        $this->authenticate($otherDoctorUser);
        $this->getJson($filePath.'?purpose=second_opinion')->assertForbidden();
        $this->getJson($filePath.'?purpose=continuity_of_care')
            ->assertOk()
            ->assertJsonPath('visits.0.records.0.diagnosis', 'Migraine');

        $this->authenticate($context['patient_user']);
        $this->getJson('/api/v1/me/medical-file/consents')
            ->assertOk()
            ->assertJsonPath('data.0.id', $consentId)
            ->assertJsonPath('data.0.active', true);
        $this->deleteJson('/api/v1/me/medical-file/consents/'.$consentId)
            ->assertOk()
            ->assertJsonPath('revoked', true);

        $this->authenticate($otherDoctorUser);
        $this->getJson($filePath.'?purpose=continuity_of_care')->assertForbidden();

        $this->assertDatabaseHas('patient_medical_file_access_log', [
            'patient_id' => $context['patient'],
            'actor_user_id' => $otherDoctorUser,
            'provider_id' => $otherProvider,
            'action' => 'read',
            'purpose' => 'continuity_of_care',
            'result' => 'allowed',
        ]);
        $this->assertDatabaseHas('patient_medical_file_access_log', [
            'patient_id' => $context['patient'],
            'actor_user_id' => $otherDoctorUser,
            'provider_id' => $otherProvider,
            'action' => 'read',
            'purpose' => 'continuity_of_care',
            'result' => 'denied',
        ]);
        $this->assertDatabaseHas('patient_medical_file_consents', [
            'id' => $consentId,
            'patient_id' => $context['patient'],
        ]);
    }

    public function test_cross_provider_sharing_stays_closed_while_g03_is_disabled(): void
    {
        config(['gates.G-03.enabled' => false]);
        $context = $this->context();
        $otherProvider = $this->makeProvider();
        $otherBranch = $this->makeBranch($otherProvider, 'CLOSED');
        $otherDoctorUser = $this->makeUser();
        $otherDoctor = $this->makeDoctorProfile($otherDoctorUser);
        $otherService = $this->makeService($otherProvider, 'CLOSED-CONSULT');
        $this->makeOffering($otherProvider, $otherBranch, $otherDoctor, $otherService);
        DB::table('providers')->where('id', $otherProvider)->update(['public_code' => 'closed123']);
        $doctorLicense = (string) DB::table('doctor_profiles')->where('id', $otherDoctor)->value('license_number');

        $this->authenticate($context['patient_user']);
        $this->postJson('/api/v1/me/medical-file/consents/preview', [
            'provider_code' => 'CLOSED123',
            'doctor_license' => $doctorLicense,
        ])->assertStatus(503);
        $this->postJson('/api/v1/me/medical-file/consents', [
            'provider_id' => $otherProvider,
            'doctor_user_id' => $otherDoctorUser,
            'purpose' => 'continuity_of_care',
        ])->assertStatus(503);

        $this->authenticate($otherDoctorUser);
        $this->getJson(
            '/api/v1/providers/'.$otherProvider.'/patients/'.$context['patient'].'/medical-file?purpose=continuity_of_care'
        )->assertStatus(503);

        $this->assertDatabaseMissing('patient_medical_file_consents', [
            'patient_id' => $context['patient'],
            'provider_id' => $otherProvider,
            'doctor_user_id' => $otherDoctorUser,
        ]);
    }

    public function test_patient_cannot_read_another_patients_longitudinal_file(): void
    {
        $context = $this->context();
        $otherPatientUser = $this->makeUser();
        $otherPatient = $this->makePatient($otherPatientUser);

        $this->authenticate($context['doctor_user']);
        $this->getJson('/api/v1/providers/'.$context['provider'].'/patients/'.$otherPatient.'/medical-file')
            ->assertForbidden();

        $this->assertDatabaseHas('patient_medical_file_access_log', [
            'patient_id' => $otherPatient,
            'actor_user_id' => $context['doctor_user'],
            'provider_id' => $context['provider'],
            'action' => 'read',
            'result' => 'denied',
        ]);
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
