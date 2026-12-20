<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use App\Authorization\ClinicalAccess;
use App\Livewire\MedicalRecordScreen;
use App\Livewire\TreatmentPlanScreen;
use App\Medical\MedicalRecords;
use App\Medical\MedicalRefused;
use App\Models\User;
use App\Services\TreatmentPlans;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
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

    public function test_a_clinic_admin_holding_every_capability_is_refused_the_note_on_the_web_screen(): void
    {
        $context = $this->context();

        $this->authenticate($context['doctor_user']);
        $this->postJson($this->recordPath($context), ['diagnosis' => 'Acute pharyngitis'])->assertCreated();

        $admin = $this->adminWithEveryCapability($context['provider']);

        $this->app['auth']->forgetGuards();
        $this->actingAs(User::query()->findOrFail($admin));

        // The visit is not theirs: the screen answers as it would for a visit that does
        // not exist, so the refusal itself says nothing about the patient.
        $this->get(route('doctor.record', [
            'provider' => $context['provider'],
            'appointment' => $context['appointment'],
        ]))->assertNotFound();
    }

    public function test_a_clinic_admin_holding_every_capability_is_refused_the_plan(): void
    {
        $context = $this->context();

        $plans = app(TreatmentPlans::class);
        $plan = $plans->open(
            $context['provider'],
            $context['patient'],
            $context['doctor'],
            $context['branch'],
            $context['doctor_user'],
        );
        $plans->addItem($context['provider'], $plan, [
            'provider_service_id' => $context['service'],
            'tooth_area' => null,
            'price_minor' => 30000,
            'sessions' => 2,
        ]);

        // The plan's own doctor reads it through the patient's app.
        $this->authenticate($context['patient_user']);
        $this->getJson('/api/v1/me/treatment-plans')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $plan);

        // The admin's answer holds nothing: the plan is not theirs to read.
        $admin = $this->adminWithEveryCapability($context['provider']);
        $this->authenticate($admin);
        $this->getJson('/api/v1/me/treatment-plans')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        // And the screen does not open for them at all.
        $this->app['auth']->forgetGuards();
        $this->actingAs(User::query()->findOrFail($admin));

        Livewire::test(TreatmentPlanScreen::class, [
            'provider' => $context['provider'],
            'patient' => $context['patient'],
        ])->assertForbidden();
    }

    public function test_a_doctor_holding_every_capability_sees_no_plan_they_did_not_write(): void
    {
        $context = $this->context();

        $plans = app(TreatmentPlans::class);
        $plan = $plans->open(
            $context['provider'],
            $context['patient'],
            $context['doctor'],
            $context['branch'],
            $context['doctor_user'],
        );

        // A second doctor of the same centre: a member, affiliated, holding every
        // capability, and not the doctor who wrote this plan.
        $intruder = $this->makeUser();
        $intruderProfile = $this->makeDoctorProfile($intruder);
        $membership = $this->makeMembership($context['provider'], $intruder);
        $this->makeAffiliation($context['provider'], $intruderProfile, $context['branch']);

        foreach (self::EVERY_CAPABILITY as $capability) {
            $this->makeCapabilityGrant($context['provider'], $membership, $capability);
        }

        $this->actingAs(User::query()->findOrFail($intruder));

        // The screen opens — they are a doctor of this centre and this patient has been
        // seen here — but the plan itself is not in it.
        $intruderView = Livewire::test(TreatmentPlanScreen::class, [
            'provider' => $context['provider'],
            'patient' => $context['patient'],
        ])->assertOk();

        $this->assertSame([], $intruderView->viewData('plans'));

        // The plan is still there for the doctor who wrote it.
        $this->actingAs(User::query()->findOrFail($context['doctor_user']));

        $doctorView = Livewire::test(TreatmentPlanScreen::class, [
            'provider' => $context['provider'],
            'patient' => $context['patient'],
        ])->assertOk();

        $shown = $doctorView->viewData('plans');
        $this->assertCount(1, $shown);
        $this->assertSame($plan, $shown[0]['id']);
    }

    public function test_the_visit_doctor_writes_and_reads_their_own_visit(): void
    {
        $context = $this->context();

        $this->authenticate($context['doctor_user']);

        $this->postJson($this->recordPath($context), [
            'diagnosis' => 'Acute pharyngitis',
            'notes' => 'Rest and fluids.',
        ])->assertCreated();

        $this->getJson($this->recordPath($context))
            ->assertOk()
            ->assertJsonPath('current.diagnosis', 'Acute pharyngitis');

        // The same doctor on the web screen, with the form they are allowed to use.
        $this->app['auth']->forgetGuards();
        $this->actingAs(User::query()->findOrFail($context['doctor_user']));

        Livewire::test(MedicalRecordScreen::class, [
            'provider' => $context['provider'],
            'appointment' => $context['appointment'],
        ])
            ->assertOk()
            ->assertSeeHtml('wire:submit="save"')
            ->assertSee(__('app.record.notes'));

        // And their own plan for that patient opens and takes an item.
        Livewire::test(TreatmentPlanScreen::class, [
            'provider' => $context['provider'],
            'patient' => $context['patient'],
        ])
            ->call('openPlan')
            ->assertSet('notice', __('app.plan.opened'))
            ->set('itemServiceId', $context['service'])
            ->set('itemPrice', '300')
            ->call('addItem')
            ->assertSet('notice', __('app.plan.item_added'));

        $this->assertSame(1, DB::table('treatment_plan_items')->count());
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

    public function test_the_patient_opens_the_web_screen_without_a_write_form(): void
    {
        $context = $this->context();

        $this->authenticate($context['doctor_user']);
        $this->postJson($this->recordPath($context), ['diagnosis' => 'Acute pharyngitis'])->assertCreated();

        $this->app['auth']->forgetGuards();
        $this->actingAs(User::query()->findOrFail($context['patient_user']));

        // The patient reads their record on the web screen too, and is not offered the
        // form: the write is the doctor's.
        Livewire::test(MedicalRecordScreen::class, [
            'provider' => $context['provider'],
            'appointment' => $context['appointment'],
        ])
            ->assertOk()
            ->assertSee('Acute pharyngitis')
            ->assertDontSeeHtml('wire:submit="save"')
            ->assertDontSee(__('app.record.correct'));

        $this->assertSame(1, DB::table('medical_records')->count());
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

        return [
            'provider' => $provider,
            'branch' => $branch,
            'service' => $service,
            'doctor' => $doctor,
            'doctor_user' => $doctorUser,
            'patient' => $patient,
            'patient_user' => $patientUser,
            'appointment' => $this->makeAppointment($provider, $branch, $offering, $doctor, $patient, null),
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
