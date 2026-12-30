<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use App\Authorization\ClinicalAccess;
use App\Medical\MedicalRecords;
use App\Medical\MedicalRefused;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * Clinical content belongs to the patient and to that visit's doctor.
 *
 * The note, the diagnosis, the plan and its items are the patient's and the treating
 * doctor's. The desk, the call centre and a platform admin may hold every capability the
 * product has and still be refused — the rule is about the person on the visit, not about
 * a capability. The centre's owner is the exception for reading only: he answers for the
 * clinic and its records, and no note opens to an edit because he asked to see it. The
 * patient reads their own record and writes none of it.
 */
final class ClinicalPrivacyTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    /** Every capability the product names today. */
    private const EVERY_CAPABILITY = ['operations', 'finance', 'clinical', 'reports', 'staff'];

    public function test_a_clinic_admin_holding_every_capability_is_refused_the_note_on_the_api(): void
    {
        $context = $this->context();

        $this->authenticate($context['doctor_user']);
        $this->postJson($this->recordPath($context), ['diagnosis' => 'Acute pharyngitis'])->assertCreated();

        // The centre's owner reads what the centre wrote, and writes none of it: no
        // capability opens the note, and the supervisor role opens it to the eye only.
        $this->authenticate($this->adminWithEveryCapability($context['provider']));

        $this->getJson($this->recordPath($context))->assertOk();

        $this->postJson($this->recordPath($context), ['diagnosis' => 'Written by the admin'])
            ->assertForbidden()
            ->assertJsonPath('reason', 'not_the_appointment_doctor');

        // Nothing was written by him: the note is still the doctor's one row.
        $this->assertSame(1, DB::table('medical_records')->count());
    }

    public function test_the_patient_reads_their_own_record_and_cannot_write_it(): void
    {
        $context = $this->context();

        $this->authenticate($context['doctor_user']);
        $this->postJson($this->recordPath($context), ['diagnosis' => 'Acute pharyngitis'])->assertCreated();

        // The policy itself: the patient is a reader on their visit and never a writer.
        $access = app(ClinicalAccess::class);
        $this->assertTrue($access->mayRead($context['provider'], $context['appointment'], $context['patient_user']));
        $this->assertFalse($access->mayWrite($context['provider'], $context['appointment'], $context['patient_user']));

        // Through the patient's own app, the record is theirs.
        $this->authenticate($context['patient_user']);
        $this->getJson('/api/v1/me/appointments/'.$context['appointment'].'/medical-record')
            ->assertOk()
            ->assertJsonPath('current.diagnosis', 'Acute pharyngitis');

        // Writing it is refused, and refused by the service's own rule rather than by
        // the provider door in front of it.
        $this->expectException(MedicalRefused::class);
        $this->expectExceptionMessage('not_the_appointment_doctor');

        app(MedicalRecords::class)->write(
            $context['provider'],
            $context['appointment'],
            $context['patient_user'],
            ['diagnosis' => 'Written by the patient'],
        );
    }

    /**
     * A clinic admin: a member of the centre, its supervisor, holding every capability.
     */
    private function adminWithEveryCapability(string $providerId): string
    {
        $userId = $this->makeUser();
        $membership = $this->makeMembership($providerId, $userId);

        DB::table('provider_role_assignments')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $providerId,
            'membership_id' => $membership,
            'role' => 'provider_supervisor',
            'status' => 'active',
            'starts_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach (self::EVERY_CAPABILITY as $capability) {
            $this->makeCapabilityGrant($providerId, $membership, $capability);
        }

        return $userId;
    }

    /**
     * @return array{provider: string, branch: string, service: string, doctor: string, doctor_user: string, patient: string, patient_user: string, appointment: string}
     */
    private function context(): array
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $service = $this->makeService($provider);

        $doctorUser = $this->makeUser();
        $doctor = $this->makeDoctorProfile($doctorUser);
        $this->makeMembership($provider, $doctorUser);
        $this->makeAffiliation($provider, $doctor, $branch);

        $offering = $this->makeOffering($provider, $branch, $doctor, $service);

        $patientUser = $this->makeUser();
        $patient = $this->makePatient($patientUser);

        $appointment = $this->makeAppointment($provider, $branch, $offering, $doctor, $patient, null, $this->justHappened());
        // The doctor has opened the visit: a note belongs to a visit that started.
        DB::table('appointments')->where('id', $appointment)->update(['status' => 'in_progress']);

        return [
            'provider' => $provider,
            'branch' => $branch,
            'service' => $service,
            'doctor' => $doctor,
            'doctor_user' => $doctorUser,
            'patient' => $patient,
            'patient_user' => $patientUser,
            'appointment' => $appointment,
        ];
    }

    /**
     * @param  array{provider: string, appointment: string}  $context
     */
    private function recordPath(array $context): string
    {
        return '/api/v1/providers/'.$context['provider'].'/appointments/'.$context['appointment'].'/medical-record';
    }

    private function authenticate(string $userId): void
    {
        $user = User::query()->findOrFail($userId);

        $this->app['auth']->forgetGuards();

        $this->withToken((string) $user->createToken('clinical-privacy-test')->plainTextToken);
    }
}
