<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use App\Authorization\ClinicalAccess;
use App\Medical\MedicalRecords;
use App\Medical\MedicalRefused;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * Clinical content belongs to the patient and to that visit's doctor.
 *
 * The note, the diagnosis, the plan and its items are not the centre's to read. A clinic
 * admin, a supervisor, the desk or a platform admin may hold every capability the product
 * has and still be refused — the rule is about the person on the visit, not about a
 * capability — and the refusal is the same for a read as for a write, on the API and on
 * the web screen. The patient reads their own record and writes none of it.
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

        // Every capability the product names, plus the supervisor role: none of them
        // opens a clinical note.
        $this->authenticate($this->adminWithEveryCapability($context['provider']));

        $this->getJson($this->recordPath($context))
            ->assertForbidden()
            ->assertJsonPath('reason', 'clinical_access_refused');

        $this->postJson($this->recordPath($context), ['diagnosis' => 'Written by the admin'])
            ->assertForbidden()
            ->assertJsonPath('reason', 'not_the_appointment_doctor');

        // Nothing was written and nothing was logged as a read.
        $this->assertSame(1, DB::table('medical_records')->count());
        $this->assertSame(0, DB::table('medical_record_access_log')->count());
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
}
