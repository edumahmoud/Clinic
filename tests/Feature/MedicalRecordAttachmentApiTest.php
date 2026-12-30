<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * Attachments on a clinical note.
 *
 * The rules under test: only the record's author uploads or deletes, readers follow the
 * record's own read rule, a refused type or an oversized file never reaches the disk,
 * the bytes leave only through a short-lived signed link, and a deleted attachment is
 * gone from both the list and the disk.
 */
final class MedicalRecordAttachmentApiTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    public function test_the_author_uploads_a_pdf_and_gets_a_signed_link(): void
    {
        $context = $this->context();
        $this->authenticate($context['doctor_user']);

        $response = $this->postJson($this->attachmentsPath($context), [
            'file' => UploadedFile::fake()->create('scan.pdf', 120, 'application/pdf'),
        ]);

        $response->assertCreated();
        $response->assertJsonPath('attachment.filename', 'scan.pdf');
        $response->assertJsonPath('attachment.mime_type', 'application/pdf');

        $path = (string) DB::table('medical_record_attachments')->value('path');
        Storage::disk('local')->assertExists($path);

        $url = (string) $response->json('attachment.download_url');
        $this->assertStringContainsString('signature=', $url);

        $download = $this->get($url);
        $download->assertOk();
    }

    public function test_a_completed_visit_takes_no_new_attachment(): void
    {
        $context = $this->context();

        // The visit is closed: a lab result that arrives later belongs to the next visit,
        // not back-filled onto this one (owner, 2026-12-30). The screen hides the button;
        // this is the server refusing the write the button would have made.
        DB::table('appointments')->where('id', $context['appointment'])->update(['status' => 'completed']);

        $this->authenticate($context['doctor_user']);

        $this->postJson($this->attachmentsPath($context), [
            'file' => UploadedFile::fake()->create('scan.pdf', 120, 'application/pdf'),
        ])
            ->assertStatus(409)
            ->assertJsonPath('reason', 'visit_closed');

        $this->assertSame(0, DB::table('medical_record_attachments')->count());
    }

    public function test_a_file_says_what_it_is_and_says_other_when_it_does_not(): void
    {
        $context = $this->context();
        $this->authenticate($context['doctor_user']);

        // The doctor names the kind: an X-ray is an image, a blood test is a lab result.
        $imaging = $this->postJson($this->attachmentsPath($context), [
            'file' => UploadedFile::fake()->create('xray.png', 80, 'image/png'),
            'kind' => 'imaging',
        ])->assertCreated();

        $imaging->assertJsonPath('attachment.kind', 'imaging');

        // A client that has not learned the field yet still uploads, and the file reads
        // as «other» rather than as nothing.
        $plain = $this->postJson($this->attachmentsPath($context), [
            'file' => UploadedFile::fake()->create('note.pdf', 60, 'application/pdf'),
        ])->assertCreated();

        $plain->assertJsonPath('attachment.kind', 'other');

        // A kind the product does not have is refused rather than stored as something else.
        $this->postJson($this->attachmentsPath($context), [
            'file' => UploadedFile::fake()->create('odd.pdf', 60, 'application/pdf'),
            'kind' => 'invoice',
        ])->assertStatus(422);
    }

    public function test_patient_consent_allows_external_doctor_to_read_batched_visit_attachments(): void
    {
        config(['gates.G-03.enabled' => true]);
        $context = $this->context();
        $this->authenticate($context['doctor_user']);
        $this->postJson($this->attachmentsPath($context), [
            'file' => UploadedFile::fake()->create('lab-result.pdf', 40, 'application/pdf'),
        ])->assertCreated();

        $patientId = (string) DB::table('appointments')
            ->where('id', $context['appointment'])
            ->value('patient_id');
        $recipientProvider = $this->makeProvider();
        $recipientBranch = $this->makeBranch($recipientProvider, 'RECEIVER');
        $recipientDoctorUser = $this->makeUser();
        $recipientDoctor = $this->makeDoctorProfile($recipientDoctorUser);
        $recipientService = $this->makeService($recipientProvider, 'RECEIVER-CONSULT');
        $this->makeOffering($recipientProvider, $recipientBranch, $recipientDoctor, $recipientService);

        $this->authenticate($context['patient_user']);
        $this->postJson('/api/v1/me/medical-file/consents', [
            'provider_id' => $recipientProvider,
            'doctor_user_id' => $recipientDoctorUser,
            'purpose' => 'continuity_of_care',
        ])->assertCreated();

        $this->authenticate($recipientDoctorUser);
        $file = $this->getJson(
            '/api/v1/providers/'.$recipientProvider.'/patients/'.$patientId.'/medical-file?purpose=continuity_of_care'
        )->assertOk();
        $file->assertJsonPath('visits.0.records.0.attachments.0.filename', 'lab-result.pdf');
        $signedUrl = (string) $file->json('visits.0.records.0.attachments.0.download_url');
        $this->get($signedUrl)->assertOk();

        $externalList = $this->getJson(
            $this->attachmentsPath($context)
                .'?purpose=continuity_of_care&consent_provider_id='.$recipientProvider
        )->assertOk();
        $externalList->assertJsonPath('data.0.filename', 'lab-result.pdf');

        $this->authenticate($context['patient_user']);
        $consentId = (string) DB::table('patient_medical_file_consents')
            ->where('patient_id', $patientId)
            ->where('provider_id', $recipientProvider)
            ->value('id');
        $this->deleteJson('/api/v1/me/medical-file/consents/'.$consentId)->assertOk();

        $this->authenticate($recipientDoctorUser);
        $this->getJson(
            '/api/v1/providers/'.$recipientProvider.'/patients/'.$patientId.'/medical-file?purpose=continuity_of_care'
        )->assertForbidden();
        $this->getJson(
            $this->attachmentsPath($context)
                .'?purpose=continuity_of_care&consent_provider_id='.$recipientProvider
        )->assertForbidden();
        $this->get($signedUrl)->assertForbidden();
    }

    public function test_a_refused_type_never_reaches_the_disk(): void
    {
        $context = $this->context();
        $this->authenticate($context['doctor_user']);

        $this->postJson($this->attachmentsPath($context), [
            'file' => UploadedFile::fake()->create('notes.txt', 4, 'text/plain'),
        ])->assertStatus(422)->assertJsonPath('reason', 'unsupported_attachment_type');

        $this->assertSame(0, DB::table('medical_record_attachments')->count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_a_file_over_the_limit_is_refused(): void
    {
        $context = $this->context();
        $this->authenticate($context['doctor_user']);

        $this->postJson($this->attachmentsPath($context), [
            'file' => UploadedFile::fake()->create('huge.pdf', 11000, 'application/pdf'),
        ])->assertStatus(422)->assertJsonPath('reason', 'attachment_too_large');

        $this->assertSame(0, DB::table('medical_record_attachments')->count());
    }

    public function test_another_doctor_neither_uploads_nor_reads(): void
    {
        $context = $this->context();
        $intruder = $this->makeUser();
        $this->makeMembership($context['provider'], $intruder);

        $this->authenticate($intruder);

        $this->postJson($this->attachmentsPath($context), [
            'file' => UploadedFile::fake()->create('scan.pdf', 40, 'application/pdf'),
        ])->assertStatus(403)->assertJsonPath('reason', 'not_the_record_author');

        $this->getJson($this->attachmentsPath($context))
            ->assertStatus(403)
            ->assertJsonPath('reason', 'not_allowed_to_read_record');
    }

    public function test_the_patient_reads_their_own_record_attachments(): void
    {
        $context = $this->context();
        $this->authenticate($context['doctor_user']);

        $this->postJson($this->attachmentsPath($context), [
            'file' => UploadedFile::fake()->create('scan.pdf', 40, 'application/pdf'),
        ])->assertCreated();

        $this->authenticate($context['patient_user']);

        $list = $this->getJson('/api/v1/me/appointments/'.$context['appointment'].'/medical-record/attachments');
        $list->assertOk();
        $list->assertJsonCount(1, 'data');
        $list->assertJsonPath('data.0.filename', 'scan.pdf');
    }

    public function test_a_stranger_cannot_read_the_attachments(): void
    {
        $context = $this->context();
        $this->authenticate($context['doctor_user']);

        $this->postJson($this->attachmentsPath($context), [
            'file' => UploadedFile::fake()->create('scan.pdf', 40, 'application/pdf'),
        ])->assertCreated();

        $stranger = $this->makeUser();
        $this->authenticate($stranger);

        $this->getJson($this->attachmentsPath($context))->assertStatus(403);

        $this->assertDatabaseHas('medical_record_access_log', [
            'provider_id' => $context['provider'],
            'appointment_id' => $context['appointment'],
            'actor_user_id' => $stranger,
            'result' => 'denied',
        ]);
    }

    public function test_the_author_deletes_an_attachment_and_the_bytes_go(): void
    {
        $context = $this->context();
        $this->authenticate($context['doctor_user']);

        $created = $this->postJson($this->attachmentsPath($context), [
            'file' => UploadedFile::fake()->create('scan.pdf', 40, 'application/pdf'),
        ])->assertCreated();

        $id = (string) $created->json('attachment.id');
        $path = (string) DB::table('medical_record_attachments')->where('id', $id)->value('path');

        $this->deleteJson($this->attachmentsPath($context).'/'.$id)->assertOk();

        Storage::disk('local')->assertMissing($path);
        $this->assertNotNull(DB::table('medical_record_attachments')->where('id', $id)->value('deleted_at'));

        $this->getJson($this->attachmentsPath($context))->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_a_reader_who_is_not_the_author_cannot_delete(): void
    {
        $context = $this->context();
        $this->authenticate($context['doctor_user']);

        $created = $this->postJson($this->attachmentsPath($context), [
            'file' => UploadedFile::fake()->create('scan.pdf', 40, 'application/pdf'),
        ])->assertCreated();

        $id = (string) $created->json('attachment.id');

        $this->authenticate($context['patient_user']);

        // The provider route refuses a caller who is not a member before the service
        // is reached at all, which is the stronger refusal of the two.
        $this->deleteJson($this->attachmentsPath($context).'/'.$id)->assertForbidden();
    }

    public function test_a_link_without_a_signature_is_refused(): void
    {
        $context = $this->context();
        $this->authenticate($context['doctor_user']);

        $created = $this->postJson($this->attachmentsPath($context), [
            'file' => UploadedFile::fake()->create('scan.pdf', 40, 'application/pdf'),
        ])->assertCreated();

        $id = (string) $created->json('attachment.id');

        $this->get('/api/v1/providers/'.$context['provider'].'/medical-records/'.$context['record'].'/attachments/'.$id.'/download')
            ->assertForbidden();
    }

    public function test_reading_an_attachment_is_recorded_in_the_access_log(): void
    {
        $context = $this->context();
        $this->authenticate($context['doctor_user']);

        $created = $this->postJson($this->attachmentsPath($context), [
            'file' => UploadedFile::fake()->create('scan.pdf', 40, 'application/pdf'),
        ])->assertCreated();

        $id = (string) $created->json('attachment.id');

        // Uploading is a write, not a read of anyone's record.
        $this->assertSame(0, DB::table('medical_record_access_log')->count());

        $this->authenticate($context['patient_user']);

        $this->getJson('/api/v1/me/appointments/'.$context['appointment'].'/medical-record/attachments')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $log = (array) DB::table('medical_record_access_log')->first();

        $this->assertSame($context['patient_user'], (string) $log['actor_user_id']);
        $this->assertSame('patient', (string) $log['actor_role']);
        $this->assertSame($context['appointment'], (string) $log['appointment_id']);
        $this->assertSame($id, (string) $log['attachment_id']);
    }

    public function test_deleting_an_attachment_records_who_removed_it(): void
    {
        $context = $this->context();
        $this->authenticate($context['doctor_user']);

        $created = $this->postJson($this->attachmentsPath($context), [
            'file' => UploadedFile::fake()->create('scan.pdf', 40, 'application/pdf'),
        ])->assertCreated();

        $id = (string) $created->json('attachment.id');

        $this->deleteJson($this->attachmentsPath($context).'/'.$id)->assertOk();

        $row = (array) DB::table('medical_record_attachments')->where('id', $id)->first();

        $this->assertNotNull($row['deleted_at']);
        $this->assertSame($context['doctor_user'], (string) $row['deleted_by_user_id']);
    }

    /**
     * @param  array<string, string>  $context
     */
    private function attachmentsPath(array $context): string
    {
        return '/api/v1/providers/'.$context['provider'].'/medical-records/'.$context['record'].'/attachments';
    }

    /**
     * @return array{provider: string, record: string, appointment: string, doctor_user: string, patient_user: string}
     */
    private function context(): array
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $doctorUser = $this->makeUser();
        $doctor = $this->makeDoctorProfile($doctorUser);
        $doctorMembership = $this->makeMembership($provider, $doctorUser);
        DB::table('provider_role_assignments')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $provider,
            'membership_id' => $doctorMembership,
            'role' => 'doctor',
            'status' => 'active',
            'starts_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $service = $this->makeService($provider);
        $offering = $this->makeOffering($provider, $branch, $doctor, $service);

        $patientUser = $this->makeUser();
        $patient = $this->makePatient($patientUser);

        $appointment = $this->makeAppointment(
            $provider,
            $branch,
            $offering,
            $doctor,
            $patient,
            null,
            // A visit that has begun and is open: nothing is attached to a booking that
            // has not happened, and nothing to a visit already closed. The patient
            // arrived, so the visit is in the record as well as open for its files.
            '2026-12-01 09:00:00',
            '2026-12-01 09:30:00',
        );
        // The doctor has opened the visit: a file belongs to a visit that started.
        DB::table('appointments')->where('id', $appointment)->update(['status' => 'in_progress']);

        $record = (string) Str::uuid();
        DB::table('medical_records')->insert([
            'id' => $record,
            'provider_id' => $provider,
            'appointment_id' => $appointment,
            'patient_id' => $patient,
            'doctor_profile_id' => $doctor,
            'diagnosis' => 'Fixture diagnosis',
            'notes' => 'Fixture notes',
            'created_at' => now(),
        ]);

        return [
            'provider' => $provider,
            'record' => $record,
            'appointment' => $appointment,
            'doctor_user' => $doctorUser,
            'patient_user' => $patientUser,
        ];
    }

    private function authenticate(string $userId): void
    {
        $user = User::query()->findOrFail($userId);

        $this->app['auth']->forgetGuards();

        $this->withToken((string) $user->createToken('medical-record-attachment-test')->plainTextToken);
    }
}
