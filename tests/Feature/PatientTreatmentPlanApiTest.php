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
 * The patient reads their own plan and the money on it, and nobody else's.
 *
 * The plan's items carry the price, the visits booked against them and the item's own
 * obligation; the visit's obligation endpoint answers with that same item obligation when
 * the visit belongs to a plan item.
 */
final class PatientTreatmentPlanApiTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_the_patient_reads_their_plan_with_its_items_visits_and_money(): void
    {
        $context = $this->context();

        $this->authenticate($context['patient_user']);

        $response = $this->getJson('/api/v1/me/treatment-plans')->assertOk();

        $response->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.status', 'active')
            ->assertJsonPath('data.0.doctor_name', 'Fixture User')
            ->assertJsonCount(1, 'data.0.items')
            ->assertJsonPath('data.0.items.0.price_minor', 180000)
            ->assertJsonPath('data.0.items.0.sessions', 3)
            ->assertJsonCount(1, 'data.0.items.0.appointments')
            ->assertJsonPath('data.0.items.0.obligation.amount_minor', 180000)
            ->assertJsonPath('data.0.items.0.obligation.paid_minor', 50000)
            ->assertJsonPath('data.0.items.0.obligation.remaining_minor', 130000);
    }

    public function test_the_visit_answers_with_the_items_obligation_and_its_money(): void
    {
        $context = $this->context();

        $this->authenticate($context['patient_user']);

        $this->getJson('/api/v1/me/appointments/'.$context['appointment'].'/obligation')
            ->assertOk()
            ->assertJsonPath('obligation.plan_item_id', $context['item'])
            ->assertJsonPath('obligation.appointment_id', $context['appointment'])
            ->assertJsonPath('obligation.amount_minor', 180000)
            ->assertJsonPath('obligation.paid_minor', 50000)
            ->assertJsonPath('obligation.remaining_minor', 130000);
    }

    public function test_another_patient_reads_nothing_of_it(): void
    {
        $context = $this->context();

        $strangerUser = $this->makeUser();
        $this->makePatient($strangerUser);

        $this->authenticate($strangerUser);

        $this->getJson('/api/v1/me/treatment-plans')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->getJson('/api/v1/me/appointments/'.$context['appointment'].'/obligation')
            ->assertNotFound();
    }

    /**
     * A patient with one plan, one item, one visit against it, and half the money paid.
     *
     * @return array{provider: string, patient_user: string, appointment: string, item: string}
     */
    private function context(): array
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $service = $this->makeService($provider);

        $doctorUser = $this->makeUser();
        $doctor = $this->makeDoctorProfile($doctorUser);
        $this->makeMembership($provider, $doctorUser);
        $offering = $this->makeOffering($provider, $branch, $doctor, $service);

        $patientUser = $this->makeUser();
        $patient = $this->makePatient($patientUser);

        $plan = (string) Str::uuid();
        DB::table('treatment_plans')->insert([
            'id' => $plan,
            'provider_id' => $provider,
            'patient_id' => $patient,
            'doctor_profile_id' => $doctor,
            'branch_id' => $branch,
            'status' => 'active',
            'opened_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $item = (string) Str::uuid();
        DB::table('treatment_plan_items')->insert([
            'id' => $item,
            'provider_id' => $provider,
            'plan_id' => $plan,
            'provider_service_id' => $service,
            'tooth_area' => '36',
            'price_minor' => 180000,
            'currency' => 'EGP',
            'sessions' => 3,
            'status' => 'planned',
            'sort_order' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $appointment = $this->makeAppointment(
            $provider,
            $branch,
            $offering,
            $doctor,
            $patient,
            null,
            now()->addDay()->toDateTimeString(),
            now()->addDay()->addMinutes(30)->toDateTimeString(),
        );

        DB::table('appointments')->where('id', $appointment)->update(['plan_item_id' => $item]);

        $obligation = (string) Str::uuid();
        DB::table('payment_obligations')->insert([
            'id' => $obligation,
            'provider_id' => $provider,
            'appointment_id' => null,
            'plan_item_id' => $item,
            'amount_minor' => 180000,
            'price_minor' => 180000,
            'currency' => 'EGP',
            'collection_policy' => 'pay_at_centre',
            'state' => 'partially_paid',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('payment_transactions')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $provider,
            'obligation_id' => $obligation,
            'type' => 'payment',
            'amount_minor' => 50000,
            'currency' => 'EGP',
            'method' => 'cash',
            'occurred_at' => now(),
            'created_at' => now(),
        ]);

        return [
            'provider' => $provider,
            'patient_user' => $patientUser,
            'appointment' => $appointment,
            'item' => $item,
        ];
    }

    private function authenticate(string $userId): void
    {
        $user = User::query()->findOrFail($userId);

        $this->withToken((string) $user->createToken('patient-plan')->plainTextToken);
    }
}
