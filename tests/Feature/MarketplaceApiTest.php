<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Booking\AppointmentHistory;
use App\Booking\BookingService;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * The patient-facing marketplace, and the reference a booking comes back with.
 *
 * A patient is not a member of the clinic they book at, so these routes carry a
 * token and nothing else; what they must never do is show a provider that is not
 * active.
 */
final class MarketplaceApiTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_a_patient_without_membership_sees_providers_and_offerings(): void
    {
        $context = $this->context();
        $this->authenticate($this->makeUser());

        $providers = $this->getJson('/api/v1/marketplace/providers');

        $providers->assertOk();
        $providers->assertJsonCount(1, 'data');
        $providers->assertJsonPath('data.0.id', $context['provider']);
        $providers->assertJsonPath('data.0.display_name', 'Fixture Clinic');

        $offerings = $this->getJson('/api/v1/marketplace/providers/'.$context['provider'].'/offerings');

        $offerings->assertOk();
        $offerings->assertJsonCount(1, 'services');
        $offerings->assertJsonCount(1, 'offerings');
        $offerings->assertJsonPath('offerings.0.id', $context['offering']);
        $offerings->assertJsonPath('offerings.0.price_minor', 25000);
    }

    public function test_the_marketplace_names_the_doctor_and_the_branch(): void
    {
        $context = $this->context();
        $patientUser = $this->makeUser();
        DB::table('patients')->where('id', $context['patient'])->update(['user_id' => $patientUser]);
        $doctorUser = (string) DB::table('doctor_profiles')->where('id', $context['doctor'])->value('user_id');
        DB::table('users')->where('id', $doctorUser)->update(['name' => 'Dr. Salma Fathy']);

        $this->authenticate($patientUser);

        $offerings = $this->getJson("/api/v1/marketplace/providers/{$context['provider']}/offerings");
        $offerings->assertOk();
        $offerings->assertJsonPath('offerings.0.doctor_name', 'Dr. Salma Fathy');
        $offerings->assertJsonPath('offerings.0.branch_name', 'Fixture Branch');

        $availability = $this->getJson(
            "/api/v1/marketplace/offerings/{$context['offering']}/availability?from=2027-06-01&to=2027-06-30"
        );
        $availability->assertOk();
        $availability->assertJsonPath('doctor_name', 'Dr. Salma Fathy');
        $availability->assertJsonPath('branch_name', 'Fixture Branch');
        $availability->assertJsonPath('slots.0.branch_name', 'Fixture Branch');
    }

    public function test_the_marketplace_requires_a_token(): void
    {
        $context = $this->context();

        $this->getJson('/api/v1/marketplace/providers')->assertUnauthorized();
        $this->getJson('/api/v1/marketplace/providers/'.$context['provider'].'/offerings')->assertUnauthorized();
    }

    public function test_a_suspended_provider_is_not_listed_and_its_offerings_are_gone(): void
    {
        $context = $this->context();
        DB::table('providers')->where('id', $context['provider'])->update(['status' => 'suspended']);

        $this->authenticate($this->makeUser());

        $providers = $this->getJson('/api/v1/marketplace/providers');
        $providers->assertOk();
        $providers->assertJsonCount(0, 'data');

        $this->getJson('/api/v1/marketplace/providers/'.$context['provider'].'/offerings')->assertNotFound();

        $this->getJson('/api/v1/marketplace/offerings/'.$context['offering'].'/availability?'.http_build_query([
            'from' => '2027-06-01',
            'to' => '2027-06-30',
        ]))->assertNotFound();
    }

    public function test_availability_is_advisory_and_public_to_signed_in_patients(): void
    {
        $context = $this->context();
        $this->authenticate($this->makeUser());

        $response = $this->getJson('/api/v1/marketplace/offerings/'.$context['offering'].'/availability?'.http_build_query([
            'from' => '2027-06-01',
            'to' => '2027-06-30',
        ]));

        $response->assertOk();
        $response->assertJsonCount(1, 'slots');
        $response->assertJsonPath('slots.0.id', $context['slot']);
        $response->assertJsonPath('timezone', 'Africa/Cairo');

        $this->getJson('/api/v1/marketplace/offerings/'.$context['offering'].'/availability?'.http_build_query([
            'from' => '2027-06-30',
            'to' => '2027-06-01',
        ]))->assertUnprocessable();
    }

    public function test_an_empty_calendar_says_whether_a_week_was_ever_published(): void
    {
        $context = $this->context();
        $this->makeSchedule($context['provider'], $context['offering']);
        $this->authenticate($this->makeUser());

        $url = '/api/v1/marketplace/offerings/'.$context['offering'].'/availability?'.http_build_query([
            'from' => '2027-06-01',
            'to' => '2027-06-30',
        ]);

        // A published week, with a free time in the window.
        $this->getJson($url)->assertOk()->assertJsonPath('has_schedule', true);

        // A published week with nothing free in the window: the patient is told the
        // period is full, not that the doctor never published anything.
        $quiet = $this->getJson('/api/v1/marketplace/offerings/'.$context['offering'].'/availability?'.http_build_query([
            'from' => '2027-09-01',
            'to' => '2027-09-30',
        ]));
        $quiet->assertOk();
        $quiet->assertJsonCount(0, 'slots');
        $quiet->assertJsonPath('has_schedule', true);

        // No week at all: the calendar is empty because nothing was published, which is
        // a different sentence to a patient than a full one.
        DB::table('doctor_schedules')->where('offering_id', $context['offering'])->delete();

        $none = $this->getJson($url);
        $none->assertOk();
        $none->assertJsonPath('has_schedule', false);
    }

    public function test_every_booking_returns_a_unique_readable_reference(): void
    {
        $context = $this->context();
        $service = app(BookingService::class);

        $first = $service->book($context['provider'], $context['slot'], $context['patient'], $context['member'], 'key-1', 'web', AppointmentHistory::PROVIDER);
        $this->makeSchedule($context['provider'], $context['offering'], 1);
        $secondSlot = $this->makeSlot($context['provider'], $context['branch'], $context['offering'], 1, '2027-06-04 09:00:00');
        $second = $service->book($context['provider'], $secondSlot, $this->makePatient(), $context['member'], 'key-2', 'web', AppointmentHistory::PROVIDER);

        // CF- plus six characters from an alphabet with no I, O, 0 or 1.
        $this->assertMatchesRegularExpression('/^CF-[A-HJ-NP-Z2-9]{6}$/', (string) $first->reference);
        $this->assertMatchesRegularExpression('/^CF-[A-HJ-NP-Z2-9]{6}$/', (string) $second->reference);
        $this->assertNotSame($first->reference, $second->reference);

        $this->assertSame(
            (string) $first->reference,
            DB::table('appointments')->where('id', $first->appointmentId)->value('booking_reference')
        );

        // A replay reports the same reference, not a new one.
        $replay = $service->book($context['provider'], $context['slot'], $context['patient'], $context['member'], 'key-1', 'web', AppointmentHistory::PROVIDER);
        $this->assertTrue($replay->replayed);
        $this->assertSame($first->reference, $replay->reference);
    }

    public function test_the_booking_api_returns_the_reference(): void
    {
        $context = $this->context();
        $userId = $this->makeUser();
        DB::table('patients')->where('id', $context['patient'])->update(['user_id' => $userId]);
        $this->authenticate($userId);

        $response = $this->postJson('/api/v1/appointments', [
            'slot_id' => $context['slot'],
            'patient_id' => $context['patient'],
        ], ['Idempotency-Key' => 'key-api-ref']);

        $response->assertCreated();
        $this->assertMatchesRegularExpression('/^CF-[A-HJ-NP-Z2-9]{6}$/', (string) $response->json('booking_reference'));
    }

    public function test_the_centre_answers_with_its_specialities_and_the_doctors_behind_them(): void
    {
        $context = $this->context();

        $specialty = (string) Str::uuid();
        DB::table('specialties')->insert([
            'id' => $specialty,
            'provider_id' => $context['provider'],
            'name' => 'تقويم',
            'sort_order' => 0,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('specialties')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $context['provider'],
            'name' => 'تخصص مقفول',
            'sort_order' => 1,
            'is_active' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('doctor_affiliations')
            ->where('provider_id', $context['provider'])
            ->where('doctor_profile_id', $context['doctor'])
            ->update(['specialty_id' => $specialty]);

        $this->authenticate($this->makeUser());

        $response = $this->getJson('/api/v1/marketplace/providers/'.$context['provider'].'/specialties');

        $response->assertOk();
        // The inactive one is not a door a patient can walk through.
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.name', 'تقويم');
        $response->assertJsonPath('data.0.doctors_count', 1);
    }

    public function test_an_offering_names_the_doctors_speciality_as_the_clinic_wrote_it(): void
    {
        $context = $this->context();

        $specialty = (string) Str::uuid();
        DB::table('specialties')->insert([
            'id' => $specialty,
            'provider_id' => $context['provider'],
            'name' => 'تقويم',
            'sort_order' => 0,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->makeAffiliation($context['provider'], $context['doctor']);
        DB::table('doctor_affiliations')
            ->where('provider_id', $context['provider'])
            ->where('doctor_profile_id', $context['doctor'])
            ->update(['specialty_id' => $specialty]);

        $this->authenticate($this->makeUser());

        $offerings = $this->getJson('/api/v1/marketplace/providers/'.$context['provider'].'/offerings');

        $offerings->assertOk();
        $offerings->assertJsonPath('offerings.0.doctor_specialty', 'تقويم');
    }

    public function test_an_offering_without_a_speciality_answers_null(): void
    {
        $context = $this->context();
        $this->authenticate($this->makeUser());

        $offerings = $this->getJson('/api/v1/marketplace/providers/'.$context['provider'].'/offerings');

        $offerings->assertOk();
        $offerings->assertJsonPath('offerings.0.doctor_specialty', null);
    }

    /**
     * @return array{provider: string, branch: string, doctor: string, offering: string, slot: string, patient: string, member: string}
     */
    private function context(): array
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $service = $this->makeService($provider);
        $doctor = $this->makeDoctorProfile();
        $offering = $this->makeOffering($provider, $branch, $doctor, $service);
        $this->makeSchedule($provider, $offering, 1);

        return [
            'provider' => $provider,
            'branch' => $branch,
            'doctor' => $doctor,
            'offering' => $offering,
            'slot' => $this->makeSlot($provider, $branch, $offering, 1, '2027-06-01 09:00:00'),
            'patient' => $this->makePatient(),
            'member' => $this->makeUser(),
        ];
    }

    private function authenticate(string $userId): void
    {
        $user = User::query()->findOrFail($userId);

        $this->withToken((string) $user->createToken('marketplace-api-test')->plainTextToken);
    }

    public function test_a_patient_without_a_membership_can_read_the_centres_branches(): void
    {
        $provider = $this->makeProvider();
        $this->makeBranch($provider, 'MAIN');
        $this->makeBranch($provider, 'SECOND');

        // A patient: a token, and no membership anywhere.
        $this->authenticate($this->makeUser());

        $response = $this->getJson('/api/v1/marketplace/providers/'.$provider.'/branches');

        $response->assertOk();
        $response->assertJsonCount(2, 'data');
        $response->assertJsonStructure(['data' => [['id', 'name', 'address', 'phone', 'opening_hours', 'timezone']]]);
    }

    public function test_the_branches_of_a_centre_need_a_token(): void
    {
        $provider = $this->makeProvider();
        $this->makeBranch($provider);

        $this->getJson('/api/v1/marketplace/providers/'.$provider.'/branches')->assertUnauthorized();
    }
}
