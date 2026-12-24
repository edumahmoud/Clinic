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
 * A doctor at the centre reads a colleague's note; nobody else does.
 *
 * The owner widened the clinical read to every doctor at the centre, from any branch,
 * and kept the rest as it was: the note's author alone writes, uploads and deletes, and
 * the desk, the call centre and the manager hold no clinical read whatever capability
 * they were granted.
 */
final class ClinicalReadAcrossTheCentreTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    public function test_a_doctor_at_another_branch_reads_the_note_and_it_is_recorded(): void
    {
        $context = $this->context();

        $this->authenticate($context['colleague_user']);

        $this->getJson($this->recordPath($context))
            ->assertOk()
            ->assertJsonPath('current.diagnosis', 'Fixture diagnosis');

        $row = (array) DB::table('medical_record_access_log')
            ->where('actor_user_id', $context['colleague_user'])
            ->first();

        $this->assertSame('doctor', (string) $row['actor_role']);
        $this->assertSame('allowed', (string) $row['result']);
        $this->assertSame($context['record'], (string) $row['medical_record_id']);
        $this->assertSame($context['appointment'], (string) $row['appointment_id']);
    }

    public function test_a_doctor_at_another_branch_reads_the_attachments(): void
    {
        $context = $this->context();
        $this->attach($context, 'scan.pdf', "%PDF-1.4\nfixture");

        $this->authenticate($context['colleague_user']);

        $this->getJson($this->attachmentsPath($context))
            ->assertOk()
            ->assertJsonPath('data.0.filename', 'scan.pdf');
    }

    public function test_a_doctor_at_another_branch_neither_writes_nor_uploads_nor_deletes(): void
    {
        $context = $this->context();
        $attachment = $this->attach($context, 'scan.pdf', "%PDF-1.4\nfixture");

        $this->authenticate($context['colleague_user']);

        // Writing the note is the visit's doctor's alone.
        $this->postJson(
            '/api/v1/providers/'.$context['provider'].'/medical-records/'.$context['record'].'/corrections',
            ['notes' => 'Second opinion'],
        )->assertForbidden();

        // So is adding a file to it, and taking one away.
        $this->postJson($this->attachmentsPath($context), [
            'file' => UploadedFile::fake()->create('other.pdf', 20, 'application/pdf'),
        ])->assertStatus(403)->assertJsonPath('reason', 'not_the_record_author');

        $this->deleteJson($this->attachmentsPath($context).'/'.$attachment)->assertForbidden();
    }

    public function test_a_doctor_at_another_centre_reads_nothing(): void
    {
        $context = $this->context();

        // A member of this centre who is a doctor somewhere else: the membership opens
        // the route, and the clinical rule still refuses the record.
        $otherProvider = $this->makeProvider();
        $otherBranch = $this->makeBranch($otherProvider, 'ELSEWHERE');
        $outsiderUser = $this->makeUser();
        $outsider = $this->makeDoctorProfile($outsiderUser);
        $this->makeAffiliation($otherProvider, $outsider, $otherBranch);
        $this->makeMembership($context['provider'], $outsiderUser);

        $this->authenticate($outsiderUser);

        $this->getJson($this->recordPath($context))
            ->assertForbidden()
            ->assertJsonPath('reason', 'clinical_access_refused');
    }

    public function test_the_desk_and_the_manager_hold_no_clinical_read_even_with_the_capability(): void
    {
        $context = $this->context();

        foreach (['reception', 'manager'] as $post) {
            $staff = $this->makeUser();
            $membership = $this->makeMembership($context['provider'], $staff);
            $this->makeCapabilityGrant($context['provider'], $membership, 'clinical');

            $this->authenticate($staff);

            $this->getJson($this->recordPath($context))
                ->assertForbidden()
                ->assertJsonPath('reason', 'clinical_access_refused');

            $this->getJson($this->attachmentsPath($context))->assertForbidden();
        }
    }

    public function test_the_patient_still_reads_their_own_note(): void
    {
        $context = $this->context();

        $this->authenticate($context['patient_user']);

        $this->getJson('/api/v1/me/appointments/'.$context['appointment'].'/medical-record')
            ->assertOk()
            ->assertJsonPath('current.diagnosis', 'Fixture diagnosis');
    }

    /**
     * @param  array<string, string>  $context
     */
    private function recordPath(array $context): string
    {
        return '/api/v1/providers/'.$context['provider'].'/appointments/'.$context['appointment'].'/medical-record';
    }

    /**
     * @param  array<string, string>  $context
     */
    private function attachmentsPath(array $context): string
    {
        return '/api/v1/providers/'.$context['provider'].'/medical-records/'.$context['record'].'/attachments';
    }

    /**
     * An attachment the note's author put there, so a reader has something to read.
     *
     * @param  array<string, string>  $context
     */
    private function attach(array $context, string $filename, string $bytes): string
    {
        $id = (string) Str::uuid();
        $path = 'medical-records/'.$context['provider'].'/'.$context['record'].'/'.$id.'.pdf';

        \Illuminate\Support\Facades\Storage::disk('local')->put($path, $bytes);
        DB::table('medical_record_attachments')->insert([
            'id' => $id,
            'provider_id' => $context['provider'],
            'medical_record_id' => $context['record'],
            'appointment_id' => $context['appointment'],
            'filename' => $filename,
            'mime_type' => 'application/pdf',
            'byte_size' => strlen($bytes),
            'disk' => 'local',
            'path' => $path,
            'checksum_sha256' => hash('sha256', $bytes),
            'uploaded_by_user_id' => $context['doctor_user'],
            'created_at' => now(),
        ]);

        return $id;
    }

    /**
     * One centre, two branches, a visit on the first, and a doctor who works at the
     * second and wrote nothing.
     *
     * @return array<string, string>
     */
    private function context(): array
    {
        $provider = $this->makeProvider();
        $mainBranch = $this->makeBranch($provider);
        $secondBranch = $this->makeBranch($provider, 'SECOND');

        $doctorUser = $this->makeUser();
        $doctor = $this->makeDoctorProfile($doctorUser);
        $this->makeMembership($provider, $doctorUser);
        $service = $this->makeService($provider);
        $offering = $this->makeOffering($provider, $mainBranch, $doctor, $service);

        $colleagueUser = $this->makeUser();
        $colleague = $this->makeDoctorProfile($colleagueUser);
        $this->makeMembership($provider, $colleagueUser);
        $this->makeAffiliation($provider, $colleague, $secondBranch);

        $patientUser = $this->makeUser();
        $patient = $this->makePatient($patientUser);

        $appointment = $this->makeAppointment(
            $provider,
            $mainBranch,
            $offering,
            $doctor,
            $patient,
            null,
            '2027-03-01 09:00:00',
            '2027-03-01 09:30:00',
        );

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
            'appointment' => $appointment,
            'record' => $record,
            'doctor_user' => $doctorUser,
            'colleague_user' => $colleagueUser,
            'patient_user' => $patientUser,
        ];
    }

    private function authenticate(string $userId): void
    {
        $user = User::query()->findOrFail($userId);

        $this->app['auth']->forgetGuards();

        $this->withToken((string) $user->createToken('clinical-read-test')->plainTextToken);
    }
}
