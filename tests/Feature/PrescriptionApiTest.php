<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * The prescription of a visit.
 *
 * Written once by the visit's own doctor, amended by appending, read by that doctor and
 * by the patient. No capability grants either side: the appointment decides.
 */
final class PrescriptionApiTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_the_visits_doctor_writes_a_script_and_the_patient_reads_it(): void
    {
        $context = $this->context();

        $this->authenticate($context['doctor_user']);

        $written = $this->postJson('/api/v1/providers/'.$context['provider'].'/appointments/'.$context['appointment'].'/prescriptions', [
            'instructions' => 'أكمل الكورس',
            'lines' => [
                [
                    'drug_name' => 'أموكسيسيلين',
                    'dose' => '500 mg',
                    'frequency' => 'كل 8 ساعات',
                    'duration' => '5 أيام',
                    'quantity' => '15 قرص',
                    'route' => 'oral',
                    'instructions' => 'بعد الأكل',
                ],
                ['drug_name' => 'باراسيتامول', 'dose' => '500 mg', 'frequency' => 'عند اللزوم'],
            ],
        ]);

        $written->assertCreated();
        $written->assertJsonPath('lines.0.drug_name', 'أموكسيسيلين');
        $written->assertJsonPath('lines.1.position', 2);
        $written->assertJsonPath('corrects_prescription_id', null);

        // The patient reads their own script through their own door.
        DB::table('patients')->where('id', $context['patient'])->update(['user_id' => $context['patient_user']]);
        $this->authenticate($context['patient_user']);

        $read = $this->getJson('/api/v1/me/appointments/'.$context['appointment'].'/prescriptions');
        $read->assertOk();
        $read->assertJsonPath('current.lines.0.drug_name', 'أموكسيسيلين');
    }

    public function test_a_script_is_not_written_on_a_visit_that_has_not_started(): void
    {
        $context = $this->context();

        // The patient arrived but the doctor has not opened the visit: a script written
        // now would reach the patient before they were seen (owner, 2026-12-30).
        DB::table('appointments')->where('id', $context['appointment'])->update(['status' => 'checked_in']);

        $this->authenticate($context['doctor_user']);

        $this->postJson('/api/v1/providers/'.$context['provider'].'/appointments/'.$context['appointment'].'/prescriptions', [
            'instructions' => 'قبل الزيارة',
            'lines' => [
                ['drug_name' => 'باراسيتامول', 'dose' => '500 mg', 'frequency' => 'عند اللزوم'],
            ],
        ])->assertStatus(409)->assertJsonPath('reason', 'visit_not_started');

        $this->assertDatabaseCount('prescriptions', 0);
    }

    public function test_a_second_script_is_refused_and_there_is_no_amendment_route(): void
    {
        $context = $this->context();
        $this->authenticate($context['doctor_user']);

        $first = $this->postJson('/api/v1/providers/'.$context['provider'].'/appointments/'.$context['appointment'].'/prescriptions', [
            'lines' => [['drug_name' => 'أموكسيسيلين', 'dose' => '500 mg']],
        ])->assertCreated();

        $this->postJson('/api/v1/providers/'.$context['provider'].'/appointments/'.$context['appointment'].'/prescriptions', [
            'lines' => [['drug_name' => 'شيء آخر']],
        ])->assertStatus(409)->assertJsonPath('reason', 'prescription_exists');

        // One way to change a sheet: the rewrite of the same one, not a second that points
        // at it. The corrections route is gone, not merely unused.
        $this->postJson('/api/v1/providers/'.$context['provider'].'/prescriptions/'.(string) $first->json('id').'/corrections', [
            'lines' => [['drug_name' => 'أموكسيسيلين', 'dose' => '1 g']],
        ])->assertStatus(404);

        $this->assertSame(1, DB::table('prescriptions')->where('appointment_id', $context['appointment'])->count());
    }

    public function test_only_the_visits_doctor_writes_and_the_owner_is_refused(): void
    {
        $context = $this->context();
        $body = ['lines' => [['drug_name' => 'أموكسيسيلين']]];

        // Another doctor at the same centre, and the centre's owner: neither writes.
        $this->authenticate($context['other_doctor_user']);
        $this->postJson('/api/v1/providers/'.$context['provider'].'/appointments/'.$context['appointment'].'/prescriptions', $body)
            ->assertForbidden()
            ->assertJsonPath('reason', 'not_the_appointment_doctor');

        $this->authenticate($context['owner']);
        $this->postJson('/api/v1/providers/'.$context['provider'].'/appointments/'.$context['appointment'].'/prescriptions', $body)
            ->assertForbidden()
            ->assertJsonPath('reason', 'not_the_appointment_doctor');

        $this->assertSame(0, DB::table('prescriptions')->count());
    }

    /**
     * @return array{provider: string, branch: string, appointment: string, patient: string, patient_user: string, doctor_user: string, other_doctor_user: string, owner: string}
     */
    public function test_saving_the_script_is_the_approval(): void
    {
        $context = $this->context();
        $this->authenticate($context['doctor_user']);

        $written = $this->postJson('/api/v1/providers/'.$context['provider'].'/appointments/'.$context['appointment'].'/prescriptions', [
            'lines' => [['drug_name' => 'أموكسيسيلين', 'dose' => '500 mg']],
        ])->assertCreated();

        // The doctor who saved it signed it, at the moment he saved it.
        $written->assertJsonPath('approved_by_user_id', $context['doctor_user']);
        $this->assertNotNull($written->json('approved_at'));
        $this->assertSame($written->json('created_at'), $written->json('approved_at'));

        // Saving the same sheet again is the same signature, moved to the last save.
        $this->travel(2)->minutes();

        $again = $this->putJson('/api/v1/providers/'.$context['provider'].'/prescriptions/'.(string) $written->json('id'), [
            'lines' => [['drug_name' => 'أموكسيسيلين', 'dose' => '1 g']],
        ])->assertOk();

        $again->assertJsonPath('approved_by_user_id', $context['doctor_user']);
        $this->assertNotSame($written->json('approved_at'), $again->json('approved_at'));
        $this->assertSame(1, DB::table('prescriptions')->where('appointment_id', $context['appointment'])->count());
    }

    public function test_the_sheet_is_rewritten_while_the_visit_is_open(): void
    {
        $context = $this->context();
        $this->authenticate($context['doctor_user']);

        $written = $this->postJson('/api/v1/providers/'.$context['provider'].'/appointments/'.$context['appointment'].'/prescriptions', [
            'lines' => [['drug_name' => 'أموكسيسيلين', 'dose' => '500 mg']],
        ])->assertCreated();

        $id = (string) $written->json('id');
        $firstSignature = (string) $written->json('approved_at');

        $this->travel(3)->minutes();

        $rewritten = $this->putJson('/api/v1/providers/'.$context['provider'].'/prescriptions/'.$id, [
            'instructions' => 'قبل الأكل',
            'lines' => [['drug_name' => 'أموكسيسيلين', 'dose' => '1 g']],
        ])->assertOk();

        // One sheet, same row: while the visit is open the words are his to fix.
        $rewritten->assertJsonPath('id', $id);
        $rewritten->assertJsonPath('lines.0.dose', '1 g');
        $rewritten->assertJsonPath('instructions', 'قبل الأكل');
        $rewritten->assertJsonPath('approved_by_user_id', $context['doctor_user']);

        // The signature is the moment he last saved, because that is what he stands behind.
        $this->assertNotSame($firstSignature, (string) $rewritten->json('approved_at'));

        $this->assertSame(1, DB::table('prescriptions')->where('appointment_id', $context['appointment'])->count());
        $this->assertSame(1, DB::table('prescription_lines')->where('prescription_id', $id)->count());
    }

    public function test_a_visit_that_has_ended_refuses_the_rewrite(): void
    {
        $context = $this->context();
        $this->authenticate($context['doctor_user']);

        $written = $this->postJson('/api/v1/providers/'.$context['provider'].'/appointments/'.$context['appointment'].'/prescriptions', [
            'lines' => [['drug_name' => 'أموكسيسيلين', 'dose' => '500 mg']],
        ])->assertCreated();

        $id = (string) $written->json('id');

        DB::table('appointments')->where('id', $context['appointment'])->update(['status' => 'completed']);

        $this->putJson('/api/v1/providers/'.$context['provider'].'/prescriptions/'.$id, [
            'lines' => [['drug_name' => 'أموكسيسيلين', 'dose' => '2 g']],
        ])->assertStatus(403)->assertJsonPath('reason', 'visit_closed');

        // The words are exactly as he left them.
        $this->assertSame('500 mg', DB::table('prescription_lines')->where('prescription_id', $id)->value('dose'));
    }

    public function test_the_old_approval_route_never_moves_a_signature_that_exists(): void
    {
        $context = $this->context();
        $this->authenticate($context['doctor_user']);

        $written = $this->postJson('/api/v1/providers/'.$context['provider'].'/appointments/'.$context['appointment'].'/prescriptions', [
            'lines' => [['drug_name' => 'أموكسيسيلين']],
        ])->assertCreated();

        $id = (string) $written->json('id');
        $before = DB::table('prescriptions')->where('id', $id)->first();

        $this->travel(2)->minutes();

        $this->postJson('/api/v1/providers/'.$context['provider'].'/prescriptions/'.$id.'/approve')->assertOk();

        $after = DB::table('prescriptions')->where('id', $id)->first();

        $this->assertSame((string) $before->approved_at, (string) $after->approved_at);
        $this->assertSame((string) $before->approved_by_user_id, (string) $after->approved_by_user_id);
    }

    private function context(): array
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $service = $this->makeService($provider);

        $doctorUser = $this->makeUser();
        $doctor = $this->makeDoctorProfile($doctorUser);
        // A doctor at a centre is on its staff list: the provider surface is the staff's.
        $this->makeMembership($provider, $doctorUser);
        $offering = $this->makeOffering($provider, $branch, $doctor, $service);

        $patientUser = $this->makeUser();
        $patient = $this->makePatient();
        DB::table('patients')->where('id', $patient)->update(['user_id' => $patientUser]);

        $appointment = $this->makeAppointment($provider, $branch, $offering, $doctor, $patient, null, $this->justHappened());
        // The doctor has opened the visit: a script belongs to a visit that started.
        DB::table('appointments')->where('id', $appointment)->update(['status' => 'in_progress']);

        $otherDoctorUser = $this->makeUser();
        $this->makeDoctorProfile($otherDoctorUser);
        $this->makeMembership($provider, $otherDoctorUser);

        $owner = $this->makeUser();
        $membership = $this->makeMembership($provider, $owner);
        DB::table('provider_role_assignments')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $provider,
            'membership_id' => $membership,
            'role' => 'provider_supervisor',
            'status' => 'active',
            'starts_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [
            'provider' => $provider,
            'branch' => $branch,
            'appointment' => $appointment,
            'patient' => $patient,
            'patient_user' => $patientUser,
            'doctor_user' => $doctorUser,
            'other_doctor_user' => $otherDoctorUser,
            'owner' => $owner,
        ];
    }

    private function authenticate(string $userId): void
    {
        $this->app['auth']->forgetGuards();

        $user = User::query()->findOrFail($userId);
        $this->withToken((string) $user->createToken('prescription-test')->plainTextToken);
    }
}
