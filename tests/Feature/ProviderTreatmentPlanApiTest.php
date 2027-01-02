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
 * The doctor's door into a treatment plan, and the only way a follow-up is booked.
 *
 * A plan is the doctor's decision about a patient he is treating: he opens it, adds what it
 * will take, and hangs each session on an item. The booking path refuses a follow-up service
 * to everyone else, which is why the plan is the only door through.
 */
final class ProviderTreatmentPlanApiTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_the_doctor_opens_a_plan_adds_an_item_and_reads_it_back(): void
    {
        $context = $this->context();

        $this->authenticate($context['doctor_user']);

        $plan = $this->postJson('/api/v1/providers/'.$context['provider'].'/treatment-plans', [
            'patient_id' => $context['patient'],
            'doctor_profile_id' => $context['doctor'],
            'branch_id' => $context['branch'],
        ])->assertStatus(201)->json('id');

        $this->postJson('/api/v1/providers/'.$context['provider'].'/treatment-plans/'.$plan.'/items', [
            'provider_service_id' => $context['service'],
            'sessions' => 3,
            'price_minor' => 180000,
        ])->assertStatus(201);

        $this->getJson('/api/v1/providers/'.$context['provider'].'/treatment-plans/'.$plan)
            ->assertOk()
            ->assertJsonPath('status', 'active')
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.sessions', 3)
            ->assertJsonPath('items.0.booked', 0)
            ->assertJsonPath('items.0.completed', 0)
            ->assertJsonPath('items.0.price_minor', 180000);
    }

    public function test_another_doctor_cannot_open_a_plan_in_his_colleague_name(): void
    {
        $context = $this->context();

        $strangerUser = $this->makeUser();
        $this->makeMembership($context['provider'], $strangerUser);
        $this->makeCapabilityGrant($context['provider'], $this->membershipOf($context['provider'], $strangerUser), 'clinical');
        $this->authenticate($strangerUser);

        $this->postJson('/api/v1/providers/'.$context['provider'].'/treatment-plans', [
            'patient_id' => $context['patient'],
            'doctor_profile_id' => $context['doctor'],
        ])->assertForbidden();
    }

    public function test_a_follow_up_is_booked_only_as_a_session_of_a_plan(): void
    {
        $context = $this->context();

        DB::table('provider_services')
            ->where('id', $context['service'])
            ->update(['kind' => 'followup']);

        // Without an item, the service is still refused: the gate is the plan, not the caller.
        $refused = app(BookingService::class)->book(
            $context['provider'],
            $context['slot'],
            $context['patient'],
            $context['doctor_user'],
            (string) Str::uuid(),
            'console',
            AppointmentHistory::PROVIDER,
        );

        $this->assertSame('conflict', $refused->status);

        $this->authenticate($context['doctor_user']);

        $plan = $this->postJson('/api/v1/providers/'.$context['provider'].'/treatment-plans', [
            'patient_id' => $context['patient'],
            'doctor_profile_id' => $context['doctor'],
        ])->assertStatus(201)->json('id');

        $item = $this->postJson('/api/v1/providers/'.$context['provider'].'/treatment-plans/'.$plan.'/items', [
            'provider_service_id' => $context['service'],
            'sessions' => 2,
        ])->assertStatus(201)->json('id');

        $booked = app(BookingService::class)->book(
            $context['provider'],
            $context['slot'],
            $context['patient'],
            $context['doctor_user'],
            (string) Str::uuid(),
            'console',
            AppointmentHistory::PROVIDER,
            $item,
        );

        $this->assertNotNull($booked->appointmentId);

        // The visit hangs on the item, and the counter the plan read answers with sees it.
        $this->assertSame(
            $item,
            (string) DB::table('appointments')->where('id', (string) $booked->appointmentId)->value('plan_item_id'),
        );

        $this->authenticate($context['doctor_user']);

        $this->getJson('/api/v1/providers/'.$context['provider'].'/treatment-plans/'.$plan)
            ->assertOk()
            ->assertJsonPath('items.0.booked', 1);
    }

    public function test_the_console_books_the_next_session_through_the_appointments_route(): void
    {
        $context = $this->context();

        DB::table('provider_services')
            ->where('id', $context['service'])
            ->update(['kind' => 'followup']);

        $this->authenticate($context['doctor_user']);

        $plan = $this->postJson('/api/v1/providers/'.$context['provider'].'/treatment-plans', [
            'patient_id' => $context['patient'],
            'doctor_profile_id' => $context['doctor'],
        ])->assertStatus(201)->json('id');

        $item = $this->postJson('/api/v1/providers/'.$context['provider'].'/treatment-plans/'.$plan.'/items', [
            'provider_service_id' => $context['service'],
            'sessions' => 3,
        ])->assertStatus(201)->json('id');

        // The route the console actually calls, with the item in the body: before this was
        // wired the visit was created without it and the counter never moved.
        $this->postJson('/api/v1/appointments', [
            'slot_id' => $context['slot'],
            'patient_id' => $context['patient'],
            'plan_item_id' => $item,
        ], ['Idempotency-Key' => (string) Str::uuid()])->assertSuccessful();

        $this->getJson('/api/v1/providers/'.$context['provider'].'/treatment-plans/'.$plan)
            ->assertOk()
            ->assertJsonPath('items.0.booked', 1);
    }

    /**
     * @return array<string, string>
     */
    private function context(): array
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $service = $this->makeService($provider);

        $doctorUser = $this->makeUser();
        $doctor = $this->makeDoctorProfile($doctorUser);
        $membershipId = $this->makeMembership($provider, $doctorUser);
        $this->makeCapabilityGrant($provider, $membershipId, 'clinical');
        $this->makeCapabilityGrant($provider, $membershipId, 'booking');

        // The doctor has to be affiliated before a plan may name him.
        DB::table('doctor_affiliations')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $provider,
            'doctor_profile_id' => $doctor,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $offering = $this->makeOffering($provider, $branch, $doctor, $service);

        $patientUser = $this->makeUser();
        $patient = $this->makePatient($patientUser);

        // A plan is only opened for a patient this centre has treated.
        $this->makeAppointment(
            $provider,
            $branch,
            $offering,
            $doctor,
            $patient,
            null,
            now()->subDays(3)->toDateTimeString(),
            now()->subDays(3)->addMinutes(30)->toDateTimeString(),
        );

        return [
            'provider' => $provider,
            'branch' => $branch,
            'service' => $service,
            'doctor' => $doctor,
            'doctor_user' => $doctorUser,
            'patient' => $patient,
            'patient_user' => $patientUser,
            'slot' => $this->makeSlot($provider, $branch, $offering, 1, '2027-08-01 09:00:00'),
        ];
    }

    private function membershipOf(string $provider, string $userId): string
    {
        return (string) DB::table('provider_memberships')
            ->where('provider_id', $provider)
            ->where('user_id', $userId)
            ->value('id');
    }

    private function authenticate(string $userId): void
    {
        $user = User::query()->findOrFail($userId);
        $this->app['auth']->forgetGuards();
        $this->withToken((string) $user->createToken('plan-api-test')->plainTextToken);
    }
}
