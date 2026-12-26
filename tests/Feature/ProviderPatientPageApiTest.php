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
 * The patient's own page at the centre: identity, visits, and the hint about the
 * medical file. The clinical content itself is not part of this answer, and the test
 * holds the rule that a role without a care relationship is never told it may read it.
 */
final class ProviderPatientPageApiTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_supervisor_reads_the_patient_page_with_their_visits_but_no_clinical_hint(): void
    {
        $context = $this->context();
        $supervisor = $this->supervisorFor($context['provider']);

        $this->authenticate($supervisor);
        $response = $this->getJson($this->path($context));

        $response->assertOk();
        $response->assertJsonPath('patient.id', $context['patient']);
        $response->assertJsonPath('patient.name', 'Fixture Patient');
        $response->assertJsonPath('stats.visits', 1);
        $response->assertJsonPath('visits.0.doctor_name', 'Fixture Doctor');
        $response->assertJsonPath('visits.0.service_name', 'استشارة');
        $response->assertJsonPath('medical_file_allowed', false);
    }

    public function test_the_next_visit_is_the_nearest_one_still_to_come_not_the_furthest(): void
    {
        $context = $this->context();

        // The page's own fixture visit sits in February. A far booking, a near one and
        // one that already happened are added: the tile must name the near one.
        $near = now()->addDays(10)->format('Y-m-d H:i:00');
        $far = now()->addDays(200)->format('Y-m-d H:i:00');

        $this->makeAppointment($context['provider'], $context['branch'], $context['offering'], $context['doctor'], $context['patient'], null, $far);
        $this->makeAppointment($context['provider'], $context['branch'], $context['offering'], $context['doctor'], $context['patient'], null, $near);
        $past = $this->makeAppointment($context['provider'], $context['branch'], $context['offering'], $context['doctor'], $context['patient'], null, now()->subDays(10)->format('Y-m-d H:i:00'));
        DB::table('appointments')->where('id', $past)->update(['status' => 'completed']);

        $this->authenticate($this->supervisorFor($context['provider']));
        $response = $this->getJson($this->path($context))->assertOk();

        $response->assertJsonPath('stats.visits', 4);
        $response->assertJsonPath('stats.completed', 1);
        // The column carries microseconds, so the minute is what is held here.
        $this->assertStringStartsWith($near, (string) $response->json('stats.next_visit_at'));
    }

    public function test_a_booked_visit_is_answered_as_booked_not_as_confirmed(): void
    {
        $context = $this->context();

        // The patient booked from their own phone at 12:33: the row says confirmed
        // because that is the visit's standing, and booked because nobody has rung yet.
        // The page that draws the file must be handed both, or it draws the wrong word.
        $id = $this->makeAppointment($context['provider'], $context['branch'], $context['offering'], $context['doctor'], $context['patient'], null, now()->addDays(3)->format('Y-m-d H:i:00'));
        DB::table('appointments')->where('id', $id)->update(['status' => 'confirmed', 'confirmation_state' => 'booked']);

        $this->authenticate($this->supervisorFor($context['provider']));
        $visits = $this->getJson($this->path($context))->assertOk()->json('visits');

        $mine = collect($visits)->firstWhere('id', $id);
        $this->assertNotNull($mine, 'the visit the patient made is on the page');
        $this->assertSame('confirmed', $mine['status']);
        $this->assertSame('booked', $mine['confirmation_state']);
    }

    public function test_reception_with_the_operations_grant_reads_the_page(): void
    {
        $context = $this->context();
        $reception = $this->makeUser();
        $membership = $this->makeMembership($context['provider'], $reception);
        $this->makeCapabilityGrant($context['provider'], $membership, 'operations');

        $this->authenticate($reception);
        $this->getJson($this->path($context))->assertOk()->assertJsonPath('stats.visits', 1);
    }

    public function test_the_treating_doctor_reads_the_page_and_is_told_the_file_is_open_to_them(): void
    {
        $context = $this->context();

        $this->authenticate($context['doctor_user']);
        $response = $this->getJson($this->path($context));

        $response->assertOk();
        $response->assertJsonPath('medical_file_allowed', true);
    }

    public function test_a_role_without_a_grant_is_refused(): void
    {
        $context = $this->context();
        $accountant = $this->makeUser();
        $membership = $this->makeMembership($context['provider'], $accountant);
        DB::table('provider_role_assignments')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $context['provider'],
            'membership_id' => $membership,
            'role' => 'accountant',
            'status' => 'active',
            'starts_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->authenticate($accountant);
        $this->getJson($this->path($context))->assertForbidden();
    }

    public function test_another_centres_patient_is_not_found_rather_than_answered(): void
    {
        $context = $this->context();
        $otherProvider = $this->makeProvider();
        $supervisor = $this->supervisorFor($otherProvider);

        $this->authenticate($supervisor);
        $this->getJson('/api/v1/providers/'.$otherProvider.'/patients/'.$context['patient'])
            ->assertNotFound()
            ->assertJsonPath('reason', 'patient_not_found');
    }

    public function test_the_appointment_list_narrows_to_one_patient(): void
    {
        $context = $this->context();
        $otherPatient = $this->makePatient($this->makeUser());
        $this->makeAppointment(
            $context['provider'],
            $context['branch'],
            $context['offering'],
            $context['doctor'],
            $otherPatient,
            null,
        );
        $supervisor = $this->supervisorFor($context['provider']);

        $this->authenticate($supervisor);
        $all = $this->getJson('/api/v1/providers/'.$context['provider'].'/appointments?per_page=50')->assertOk();
        $this->assertSame(2, $all->json('meta.total'));

        $narrowed = $this->getJson(
            '/api/v1/providers/'.$context['provider'].'/appointments?per_page=50&patient_id='.$context['patient']
        )->assertOk();

        $narrowed->assertJsonPath('meta.total', 1);
        $narrowed->assertJsonPath('data.0.patient_id', $context['patient']);
    }

    /**
     * @return array{provider: string, branch: string, doctor: string, doctor_user: string, patient: string, patient_user: string, appointment: string, offering: string}
     */
    private function context(): array
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $service = $this->makeService($provider);

        $doctorUser = $this->makeUser();
        $doctor = $this->makeDoctorProfile($doctorUser);
        DB::table('users')->where('id', $doctorUser)->update(['name' => 'Fixture Doctor']);
        $membership = $this->makeMembership($provider, $doctorUser);
        $this->makeCapabilityGrant($provider, $membership, 'clinical');

        $offering = $this->makeOffering($provider, $branch, $doctor, $service);

        $patientUser = $this->makeUser();
        $patient = $this->makePatient($patientUser);
        DB::table('patients')->where('id', $patient)->update(['display_name' => 'Fixture Patient']);

        $appointment = $this->makeAppointment($provider, $branch, $offering, $doctor, $patient, null);

        return [
            'provider' => $provider,
            'branch' => $branch,
            'doctor' => $doctor,
            'doctor_user' => $doctorUser,
            'patient' => $patient,
            'patient_user' => $patientUser,
            'appointment' => $appointment,
            'offering' => $offering,
        ];
    }

    private function supervisorFor(string $provider): string
    {
        $supervisor = $this->makeUser();
        $membership = $this->makeMembership($provider, $supervisor);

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

        return $supervisor;
    }

    /**
     * @param  array{provider: string, patient: string}  $context
     */
    private function path(array $context): string
    {
        return '/api/v1/providers/'.$context['provider'].'/patients/'.$context['patient'];
    }

    private function authenticate(string $userId): void
    {
        $user = User::query()->findOrFail($userId);

        $this->app['auth']->forgetGuards();

        $this->withToken((string) $user->createToken('provider-patient-page-api-test')->plainTextToken);
    }
}
