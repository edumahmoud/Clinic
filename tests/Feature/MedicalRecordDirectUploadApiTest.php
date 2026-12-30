<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Medical\MedicalRecordAttachments;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * The upload that goes round the API.
 *
 * The browser is handed a short-lived PUT and sends the bytes to the bucket itself, so
 * the 4.5 MB request body the serverless function refuses stops mattering. What the API
 * still decides, and what is under test here: who may upload, what type, how large, that
 * the object recorded is the object signed for, and that a substituted or relabelled file
 * never becomes a clinical document.
 */
final class MedicalRecordDirectUploadApiTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    private const PDF = "%PDF-1.4\nfixture scan";

    private const PNG = "\x89PNG\r\n\x1A\nfixture scan";

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('s3');
        config(['medical.attachments_disk' => 's3']);

        // A presigned PUT, as the bucket would hand one out. The bytes still land on the
        // fake disk, so the record step is exercised for real.
        Storage::disk('s3')->buildTemporaryUploadUrlsUsing(
            fn (string $path, mixed $expiration, array $options = []): array => [
                'url' => 'https://bucket.example/'.$path.'?X-Amz-Signature=fixture',
                'headers' => $options,
            ]
        );
    }

    public function test_the_author_signs_an_upload_and_records_the_object(): void
    {
        $context = $this->context();
        $this->authenticate($context['doctor_user']);

        $signed = $this->postJson($this->path($context).'/sign', [
            'filename' => 'panoramic.png',
            'mime_type' => 'image/png',
            'byte_size' => strlen(self::PNG),
        ])->assertOk();

        $signed->assertJsonPath('upload.method', 'PUT');
        $signed->assertJsonPath('limits.max_bytes', MedicalRecordAttachments::MAX_BYTES);
        $this->assertSame(52428800, MedicalRecordAttachments::MAX_BYTES);
        $this->assertStringContainsString('X-Amz-Signature', (string) $signed->json('upload.url'));

        $path = (string) $signed->json('upload.path');
        $this->assertStringStartsWith('medical-records/'.$context['provider'].'/'.$context['record'].'/', $path);

        Storage::disk('s3')->put($path, self::PNG);

        $recorded = $this->postJson($this->path($context).'/record', [
            'path' => $path,
            'filename' => 'panoramic.png',
            'mime_type' => 'image/png',
            'byte_size' => strlen(self::PNG),
        ])->assertCreated();

        $recorded->assertJsonPath('attachment.filename', 'panoramic.png');
        $recorded->assertJsonPath('attachment.byte_size', strlen(self::PNG));

        $row = (array) DB::table('medical_record_attachments')->first();

        $this->assertSame($path, (string) $row['path']);
        $this->assertSame('s3', (string) $row['disk']);
        $this->assertSame(hash('sha256', self::PNG), (string) $row['checksum_sha256']);
        $this->assertSame($context['doctor_user'], (string) $row['uploaded_by_user_id']);

        // And it reads like any other attachment.
        $this->getJson($this->path($context))
            ->assertOk()
            ->assertJsonPath('data.0.filename', 'panoramic.png');
    }

    public function test_a_file_over_the_ceiling_is_refused_before_anything_is_signed(): void
    {
        $context = $this->context();
        $this->authenticate($context['doctor_user']);

        $this->postJson($this->path($context).'/sign', [
            'filename' => 'huge.pdf',
            'mime_type' => 'application/pdf',
            'byte_size' => MedicalRecordAttachments::MAX_BYTES + 1,
        ])->assertStatus(422)->assertJsonPath('reason', 'attachment_too_large');

        $this->assertSame(0, DB::table('medical_record_attachments')->count());
    }

    public function test_only_the_notes_author_may_sign_or_record(): void
    {
        $context = $this->context();

        $colleague = $this->makeUser();
        $colleagueProfile = $this->makeDoctorProfile($colleague);
        $this->makeMembership($context['provider'], $colleague);
        $this->makeAffiliation($context['provider'], $colleagueProfile);

        $this->authenticate($colleague);

        $this->postJson($this->path($context).'/sign', [
            'filename' => 'scan.pdf',
            'mime_type' => 'application/pdf',
            'byte_size' => strlen(self::PDF),
        ])->assertStatus(403)->assertJsonPath('reason', 'not_the_record_author');

        $this->postJson($this->path($context).'/record', [
            'path' => 'medical-records/'.$context['provider'].'/'.$context['record'].'/'.Str::uuid().'.pdf',
            'filename' => 'scan.pdf',
            'mime_type' => 'application/pdf',
            'byte_size' => strlen(self::PDF),
        ])->assertStatus(403)->assertJsonPath('reason', 'not_the_record_author');
    }

    public function test_the_object_has_to_be_the_size_that_was_signed_for(): void
    {
        $context = $this->context();
        $this->authenticate($context['doctor_user']);

        $path = 'medical-records/'.$context['provider'].'/'.$context['record'].'/'.Str::uuid().'.pdf';
        Storage::disk('s3')->put($path, self::PDF);

        $this->postJson($this->path($context).'/record', [
            'path' => $path,
            'filename' => 'scan.pdf',
            'mime_type' => 'application/pdf',
            'byte_size' => strlen(self::PDF) + 500,
        ])->assertStatus(422)->assertJsonPath('reason', 'attachment_size_mismatch');

        // The object is gone too: a file nobody can record is not left lying in the bucket.
        Storage::disk('s3')->assertMissing($path);
        $this->assertSame(0, DB::table('medical_record_attachments')->count());
    }

    public function test_the_object_has_to_be_the_type_it_claims(): void
    {
        $context = $this->context();
        $this->authenticate($context['doctor_user']);

        // A PDF uploaded as a PNG: the bytes say otherwise.
        $path = 'medical-records/'.$context['provider'].'/'.$context['record'].'/'.Str::uuid().'.png';
        Storage::disk('s3')->put($path, self::PDF);

        $this->postJson($this->path($context).'/record', [
            'path' => $path,
            'filename' => 'scan.png',
            'mime_type' => 'image/png',
            'byte_size' => strlen(self::PDF),
        ])->assertStatus(422)->assertJsonPath('reason', 'attachment_type_mismatch');

        Storage::disk('s3')->assertMissing($path);
    }

    public function test_a_path_that_is_not_this_notes_is_refused(): void
    {
        $context = $this->context();
        $this->authenticate($context['doctor_user']);

        $otherRecord = (string) Str::uuid();
        $path = 'medical-records/'.$context['provider'].'/'.$otherRecord.'/'.Str::uuid().'.pdf';
        Storage::disk('s3')->put($path, self::PDF);

        $this->postJson($this->path($context).'/record', [
            'path' => $path,
            'filename' => 'scan.pdf',
            'mime_type' => 'application/pdf',
            'byte_size' => strlen(self::PDF),
        ])->assertStatus(422)->assertJsonPath('reason', 'attachment_path_not_ours');
    }

    public function test_an_object_that_never_arrived_is_refused(): void
    {
        $context = $this->context();
        $this->authenticate($context['doctor_user']);

        $this->postJson($this->path($context).'/record', [
            'path' => 'medical-records/'.$context['provider'].'/'.$context['record'].'/'.Str::uuid().'.pdf',
            'filename' => 'scan.pdf',
            'mime_type' => 'application/pdf',
            'byte_size' => strlen(self::PDF),
        ])->assertStatus(422)->assertJsonPath('reason', 'attachment_upload_missing');
    }

    public function test_a_type_the_clinic_does_not_take_is_refused(): void
    {
        $context = $this->context();
        $this->authenticate($context['doctor_user']);

        $this->postJson($this->path($context).'/sign', [
            'filename' => 'notes.txt',
            'mime_type' => 'text/plain',
            'byte_size' => 10,
        ])->assertStatus(422)->assertJsonPath('reason', 'unsupported_attachment_type');
    }

    /**
     * @param  array<string, string>  $context
     */
    private function path(array $context): string
    {
        return '/api/v1/providers/'.$context['provider'].'/medical-records/'.$context['record'].'/attachments';
    }

    /**
     * @return array{provider: string, record: string, appointment: string, doctor_user: string}
     */
    private function context(): array
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $doctorUser = $this->makeUser();
        $doctor = $this->makeDoctorProfile($doctorUser);
        $this->makeMembership($provider, $doctorUser);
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
        ];
    }

    private function authenticate(string $userId): void
    {
        $user = User::query()->findOrFail($userId);

        $this->app['auth']->forgetGuards();

        $this->withToken((string) $user->createToken('direct-upload-test')->plainTextToken);
    }
}
