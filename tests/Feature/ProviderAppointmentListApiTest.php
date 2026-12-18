<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * The front desk's appointment list.
 *
 * The rules under test: the row carries the names behind the identifiers (a counter
 * cannot work from UUIDs), the patient's phone comes from the patient record or the
 * linked user, the filters narrow the same provider's rows, and a member of another
 * provider never sees them.
 */
final class ProviderAppointmentListApiTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_a_row_carries_the_names_and_the_patient_phone(): void
    {
        $context = $this->context();

        $this->authenticate($context['user']);

        $response = $this->getJson('/api/v1/providers/'.$context['provider'].'/appointments?from=2027-02-01&to=2027-02-01');

        $response->assertOk();
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.patient_name', 'Fixture Patient');
        $response->assertJsonPath('data.0.patient_phone', '+201000000001');
        $response->assertJsonPath('data.0.doctor_name', 'Dr Fixture');
        $response->assertJsonPath('data.0.branch_name', 'Fixture Branch');
        $response->assertJsonPath('data.0.service_name', 'استشارة');
        $response->assertJsonPath('data.0.service_name_en', 'Consultation');
    }

    public function test_the_phone_falls_back_to_the_linked_user(): void
    {
        $context = $this->context();
        $patientUser = $this->makeUser();
        DB::table('users')->where('id', $patientUser)->update(['phone' => '+201000000002']);

        $patient = $this->makePatient($patientUser);
        DB::table('patients')->where('id', $patient)->update(['phone' => null]);

        $this->makeAppointment(
            $context['provider'],
            $context['branch'],
            $context['offering'],
            $context['doctor'],
            $patient,
            null,
            '2027-02-02 09:00:00',
            '2027-02-02 09:30:00',
        );

        $this->authenticate($context['user']);

        $this->getJson('/api/v1/providers/'.$context['provider'].'/appointments?from=2027-02-02&to=2027-02-02')
            ->assertOk()
            ->assertJsonPath('data.0.patient_phone', '+201000000002');
    }

    public function test_the_filters_narrow_the_list(): void
    {
        $context = $this->context();
        $otherDoctor = $this->makeDoctorProfile();

        $this->makeAppointment(
            $context['provider'],
            $context['branch'],
            $context['offering'],
            $otherDoctor,
            $context['patient'],
            null,
            '2027-02-03 11:00:00',
            '2027-02-03 11:30:00',
        );

        $this->authenticate($context['user']);

        $byDoctor = $this->getJson('/api/v1/providers/'.$context['provider'].'/appointments?doctor='.$context['doctor']);
        $byDoctor->assertOk();
        $byDoctor->assertJsonCount(1, 'data');

        $byStatus = $this->getJson('/api/v1/providers/'.$context['provider'].'/appointments?status=completed');
        $byStatus->assertOk();
        $byStatus->assertJsonCount(0, 'data');

        $byBranch = $this->getJson('/api/v1/providers/'.$context['provider'].'/appointments?branch_id='.$context['branch']);
        $byBranch->assertOk();
        $byBranch->assertJsonCount(2, 'data');
    }

    public function test_the_search_matches_the_patient_name_or_the_booking_reference(): void
    {
        $context = $this->context();
        $this->authenticate($context['user']);

        $reference = (string) DB::table('appointments')->value('booking_reference');

        $byName = $this->getJson('/api/v1/providers/'.$context['provider'].'/appointments?q=Fixture');
        $byName->assertOk();
        $byName->assertJsonCount(1, 'data');

        $byReference = $this->getJson('/api/v1/providers/'.$context['provider'].'/appointments?q='.$reference);
        $byReference->assertOk();
        $byReference->assertJsonCount(1, 'data');
        $byReference->assertJsonPath('data.0.booking_reference', $reference);

        $this->getJson('/api/v1/providers/'.$context['provider'].'/appointments?q=Nobody')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_a_member_of_another_provider_never_sees_these_rows(): void
    {
        $context = $this->context();
        $stranger = $this->makeUser();
        $this->makeMembership($this->makeProvider(), $stranger);

        $this->authenticate($stranger);

        $this->getJson('/api/v1/providers/'.$context['provider'].'/appointments')->assertForbidden();
    }

    /**
     * @return array{provider: string, branch: string, doctor: string, offering: string, patient: string, user: string}
     */
    private function context(): array
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $doctorUser = $this->makeUser();
        DB::table('users')->where('id', $doctorUser)->update(['name' => 'Dr Fixture']);
        $doctor = $this->makeDoctorProfile($doctorUser);
        $service = $this->makeService($provider);
        $offering = $this->makeOffering($provider, $branch, $doctor, $service);
        $patient = $this->makePatient();
        DB::table('patients')->where('id', $patient)->update(['phone' => '+201000000001']);

        $this->makeAppointment(
            $provider,
            $branch,
            $offering,
            $doctor,
            $patient,
            null,
            '2027-02-01 09:00:00',
            '2027-02-01 09:30:00',
        );

        $user = $this->makeUser();
        $membership = $this->makeMembership($provider, $user);
        $this->makeCapabilityGrant($provider, $membership, 'operations');

        return [
            'provider' => $provider,
            'branch' => $branch,
            'doctor' => $doctor,
            'offering' => $offering,
            'patient' => $patient,
            'user' => $user,
        ];
    }

    private function authenticate(string $userId): void
    {
        $user = User::query()->findOrFail($userId);

        $this->app['auth']->forgetGuards();

        $this->withToken((string) $user->createToken('provider-appointment-list-test')->plainTextToken);
    }
}
