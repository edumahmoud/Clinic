<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * The clinical note of one visit.
 *
 * The row is immutable: a correction is a new record pointing at the one it
 * corrects, so the original text never changes. The database enforces the shape
 * (append-only, the appointment's doctor and patient, one original per visit) and
 * the service enforces who may act.
 */
final class MedicalRecordApiTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_the_appointment_doctor_writes_the_note_and_the_patient_reads_it(): void
    {
        $context = $this->context();

        $this->authenticate($context['doctor_user']);

        $created = $this->postJson($this->recordPath($context), [
            'diagnosis' => 'Acute pharyngitis',
            'notes' => 'Rest and fluids; review in a week if the fever persists.',
        ]);

        $created->assertCreated();
        $created->assertJsonPath('current.diagnosis', 'Acute pharyngitis');
        $created->assertJsonPath('current.doctor_profile_id', $context['doctor']);
        $created->assertJsonCount(1, 'records');

        $this->authenticate($context['patient_user']);

        $read = $this->getJson('/api/v1/me/appointments/'.$context['appointment'].'/medical-record');
        $read->assertOk();
        $read->assertJsonPath('current.notes', 'Rest and fluids; review in a week if the fever persists.');
        $read->assertJsonCount(1, 'records');
    }

    public function test_a_record_needs_a_diagnosis_or_notes(): void
    {
        $context = $this->context();
        $this->authenticate($context['doctor_user']);

        $this->postJson($this->recordPath($context), ['diagnosis' => '   ', 'notes' => ''])
            ->assertUnprocessable();

        // Notes alone are enough.
        $this->postJson($this->recordPath($context), ['notes' => 'Seen, no complaint.'])
            ->assertCreated()
            ->assertJsonPath('current.diagnosis', null);
    }

    public function test_a_note_is_not_written_on_a_visit_that_has_not_started(): void
    {
        $context = $this->context();

        // The patient is in the building but the doctor has not opened the visit: there
        // is nothing to write about yet (owner, 2026-12-30).
        DB::table('appointments')->where('id', $context['appointment'])->update(['status' => 'checked_in']);

        $this->authenticate($context['doctor_user']);

        $this->postJson($this->recordPath($context), ['notes' => 'Written before the visit.'])
            ->assertStatus(409)
            ->assertJsonPath('reason', 'visit_not_started');

        $this->assertDatabaseCount('medical_records', 0);
    }

    public function test_only_the_appointment_doctor_writes_the_note(): void
    {
        $context = $this->context();
        $otherDoctorUser = $this->makeUser();
        $this->makeDoctorProfile($otherDoctorUser);
        $this->makeMembership($context['provider'], $otherDoctorUser);

        $this->authenticate($otherDoctorUser);

        $this->postJson($this->recordPath($context), ['diagnosis' => 'Something else'])
            ->assertForbidden()
            ->assertJsonPath('reason', 'not_the_appointment_doctor');
    }

    public function test_the_author_corrects_at_any_time_and_the_chain_keeps_the_original(): void
    {
        $context = $this->context();
        $this->authenticate($context['doctor_user']);

        $created = $this->postJson($this->recordPath($context), ['diagnosis' => 'Pharyngitis']);
        $created->assertCreated();
        $recordId = (string) $created->json('current.id');

        // A correction much later is fine: there is no same-day window.
        $corrected = $this->postJson(
            '/api/v1/providers/'.$context['provider'].'/medical-records/'.$recordId.'/corrections',
            ['diagnosis' => 'Streptococcal pharyngitis', 'notes' => 'Culture confirmed.']
        );

        $corrected->assertCreated();
        $corrected->assertJsonCount(2, 'records');
        $corrected->assertJsonPath('current.diagnosis', 'Streptococcal pharyngitis');
        $corrected->assertJsonPath('records.0.diagnosis', 'Pharyngitis');
        $corrected->assertJsonPath('records.1.corrects_record_id', $recordId);

        // The original row is untouched.
        $this->assertSame(
            'Pharyngitis',
            DB::table('medical_records')->where('id', $recordId)->value('diagnosis')
        );
    }

    public function test_only_the_author_corrects_the_record(): void
    {
        $context = $this->context();
        $this->authenticate($context['doctor_user']);

        $recordId = (string) $this->postJson($this->recordPath($context), ['diagnosis' => 'Pharyngitis'])
            ->json('current.id');

        $otherDoctorUser = $this->makeUser();
        $this->makeDoctorProfile($otherDoctorUser);
        $this->makeMembership($context['provider'], $otherDoctorUser);
        $this->authenticate($otherDoctorUser);

        $this->postJson(
            '/api/v1/providers/'.$context['provider'].'/medical-records/'.$recordId.'/corrections',
            ['diagnosis' => 'Changed by someone else']
        )->assertForbidden()->assertJsonPath('reason', 'not_the_appointment_doctor');
    }

    public function test_a_patient_cannot_read_another_patients_record(): void
    {
        $context = $this->context();
        $this->authenticate($context['doctor_user']);
        $this->postJson($this->recordPath($context), ['diagnosis' => 'Pharyngitis'])->assertCreated();

        $this->authenticate($this->makeUser());

        $this->getJson('/api/v1/me/appointments/'.$context['appointment'].'/medical-record')
            ->assertForbidden()
            ->assertJsonPath('reason', 'not_your_record');
    }

    public function test_a_supervisor_reads_the_note_and_still_cannot_write_it(): void
    {
        $context = $this->context();
        $this->authenticate($context['doctor_user']);
        $this->postJson($this->recordPath($context), ['diagnosis' => 'Pharyngitis'])->assertCreated();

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

        // The centre's owner reads its records: he answers for the clinic and for what
        // its doctors wrote about its patients.
        $this->getJson($this->recordPath($context))
            ->assertOk()
            ->assertJsonPath('current.diagnosis', 'Pharyngitis');

        // A capability still is not a key: the clinical grant adds nothing to the role.
        $this->makeCapabilityGrant($context['provider'], $membershipId, 'clinical');

        $this->getJson($this->recordPath($context))->assertOk();

        // And the hand stays off: writing the note is the visit's own doctor's, so the
        // manager who can read it cannot author it.
        $this->postJson($this->recordPath($context), ['diagnosis' => 'Written by the manager'])
            ->assertForbidden()
            ->assertJsonPath('reason', 'not_the_appointment_doctor');
    }

    public function test_every_read_is_logged_without_the_clinical_text(): void
    {
        $context = $this->context();
        $this->authenticate($context['doctor_user']);
        $this->postJson($this->recordPath($context), [
            'diagnosis' => 'Acute pharyngitis',
            'notes' => 'Rest and fluids.',
        ])->assertCreated();

        // The doctor reads their own note, then the patient reads theirs.
        $doctorMembership = (string) DB::table('provider_memberships')
            ->where('provider_id', $context['provider'])
            ->where('user_id', $context['doctor_user'])
            ->value('id');
        $this->makeCapabilityGrant($context['provider'], $doctorMembership, 'clinical');

        $this->getJson($this->recordPath($context))->assertOk();
        $this->authenticate($context['patient_user']);
        $this->getJson('/api/v1/me/appointments/'.$context['appointment'].'/medical-record')->assertOk();

        $rows = DB::table('medical_record_access_log')
            ->where('appointment_id', $context['appointment'])
            ->orderBy('occurred_at')
            ->get();

        $this->assertCount(2, $rows);

        // Two reads in the same microsecond have no order, so the rows are read by
        // the role they recorded.
        $byRole = $rows->keyBy(static fn (object $row): string => (string) $row->actor_role);

        $this->assertSame($context['doctor_user'], (string) $byRole['doctor']->actor_user_id);
        $this->assertSame($context['provider'], (string) $byRole['doctor']->provider_id);
        $this->assertSame($context['patient_user'], (string) $byRole['patient']->actor_user_id);

        // The log holds no clinical content: nothing to leak, nothing to correct. It
        // does name the note, the purpose and the consenting centre, so a wider reader
        // set can still be answered for.
        $columns = Schema::getColumnListing('medical_record_access_log');
        $this->assertSame(
            [
                'id',
                'provider_id',
                'appointment_id',
                'attachment_id',
                'medical_record_id',
                'actor_user_id',
                'actor_role',
                'purpose',
                'consent_provider_id',
                'occurred_at',
                'result',
            ],
            $columns
        );
    }

    public function test_a_refused_read_is_not_logged_as_a_read(): void
    {
        $context = $this->context();
        $this->authenticate($context['doctor_user']);
        $this->postJson($this->recordPath($context), ['diagnosis' => 'Pharyngitis'])->assertCreated();

        $stranger = $this->makeUser();
        $this->authenticate($stranger);
        $this->getJson('/api/v1/me/appointments/'.$context['appointment'].'/medical-record')
            ->assertForbidden();

        $supervisor = $this->makeUser();
        $this->makeMembership($context['provider'], $supervisor);
        $this->authenticate($supervisor);
        $this->getJson($this->recordPath($context))->assertForbidden();

        $this->assertSame(0, DB::table('medical_record_access_log')->count());
    }

    public function test_a_member_with_the_clinical_capability_reads_nothing_and_the_log_cannot_be_edited(): void
    {
        $context = $this->context();
        $this->authenticate($context['doctor_user']);
        $this->postJson($this->recordPath($context), ['diagnosis' => 'Pharyngitis'])->assertCreated();

        $nurse = $this->makeUser();
        $membershipId = $this->makeMembership($context['provider'], $nurse);
        $this->makeCapabilityGrant($context['provider'], $membershipId, 'clinical');

        $this->authenticate($nurse);
        $this->getJson($this->recordPath($context))->assertForbidden();

        // A refused read leaves no trace, because it was not a read.
        $this->assertSame(0, DB::table('medical_record_access_log')->count());

        // The doctor's own read is what the log records, and the row cannot be edited.
        $this->authenticate($context['doctor_user']);
        $this->getJson($this->recordPath($context))->assertOk();

        $this->assertSame('doctor', DB::table('medical_record_access_log')->value('actor_role'));

        $id = (string) DB::table('medical_record_access_log')->value('id');

        $this->expectException(QueryException::class);
        DB::table('medical_record_access_log')->where('id', $id)->update(['actor_role' => 'patient']);
    }

    public function test_a_correction_corrects_the_newest_record_only(): void
    {
        $context = $this->context();
        $this->authenticate($context['doctor_user']);

        $original = (string) $this->postJson($this->recordPath($context), ['diagnosis' => 'Pharyngitis'])
            ->assertCreated()
            ->json('current.id');

        $correction = (string) $this->postJson(
            "/api/v1/providers/{$context['provider']}/medical-records/{$original}/corrections",
            ['diagnosis' => 'Acute pharyngitis'],
        )->assertCreated()->json('current.id');

        // Correcting the original again would fork the chain: refused.
        $this->postJson(
            "/api/v1/providers/{$context['provider']}/medical-records/{$original}/corrections",
            ['notes' => 'Second opinion'],
        )->assertStatus(409)->assertJsonPath('reason', 'correction_must_target_the_latest_record');

        // The tip is the only record a new correction may point at.
        $this->postJson(
            "/api/v1/providers/{$context['provider']}/medical-records/{$correction}/corrections",
            ['notes' => 'Reviewed'],
        )->assertCreated();

        $this->assertSame(3, DB::table('medical_records')->count());
    }

    public function test_the_database_refuses_a_forked_chain(): void
    {
        $context = $this->context();
        $this->authenticate($context['doctor_user']);

        $original = (string) $this->postJson($this->recordPath($context), ['diagnosis' => 'Pharyngitis'])
            ->assertCreated()
            ->json('current.id');

        $this->postJson(
            "/api/v1/providers/{$context['provider']}/medical-records/{$original}/corrections",
            ['notes' => 'First correction'],
        )->assertCreated();

        // The second correction of the same record is a fork, and the unique key says no.
        $this->expectException(QueryException::class);

        DB::table('medical_records')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $context['provider'],
            'appointment_id' => $context['appointment'],
            'patient_id' => $context['patient'],
            'doctor_profile_id' => $context['doctor'],
            'notes' => 'Forked correction',
            'corrects_record_id' => $original,
            'created_at' => now(),
        ]);
    }

    public function test_one_original_record_per_appointment_and_the_row_never_changes(): void
    {
        $context = $this->context();
        $this->authenticate($context['doctor_user']);

        $this->postJson($this->recordPath($context), ['diagnosis' => 'Pharyngitis'])->assertCreated();

        $this->postJson($this->recordPath($context), ['diagnosis' => 'A second original'])
            ->assertStatus(409)
            ->assertJsonPath('reason', 'medical_record_exists');

        $recordId = (string) DB::table('medical_records')->where('appointment_id', $context['appointment'])->value('id');

        $this->expectException(QueryException::class);
        DB::table('medical_records')->where('id', $recordId)->update(['diagnosis' => 'Rewritten']);
    }

    public function test_the_database_refuses_a_note_by_another_doctor_or_for_another_patient(): void
    {
        $context = $this->context();
        $otherDoctor = $this->makeDoctorProfile();
        $otherPatient = $this->makePatient();

        $this->expectException(QueryException::class);

        DB::table('medical_records')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $context['provider'],
            'appointment_id' => $context['appointment'],
            'patient_id' => $otherPatient,
            'doctor_profile_id' => $otherDoctor,
            'diagnosis' => 'Not this appointment',
            'created_at' => now(),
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

        $appointment = $this->makeAppointment($provider, $branch, $offering, $doctor, $patient, null, $this->justHappened());
        // The doctor has opened the visit. A note is written on a visit that started, not
        // on one whose clock happens to have passed.
        DB::table('appointments')->where('id', $appointment)->update(['status' => 'in_progress']);

        return [
            'provider' => $provider,
            'branch' => $branch,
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

        $this->withToken((string) $user->createToken('medical-record-api-test')->plainTextToken);
    }
}
