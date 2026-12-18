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
 * Money and the appointment flow are capabilities, not membership.
 *
 * An active membership is enough to read the provider; it is not enough to take a
 * payment, and it is not enough to move an appointment through its states.
 */
final class ProviderCapabilityTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_a_booking_employee_cannot_take_payments_or_move_appointments(): void
    {
        $context = $this->context();
        $employee = $this->memberWithRole($context['provider'], 'booking_employee');
        $this->authenticate($employee);

        $this->getJson("/api/v1/providers/{$context['provider']}/appointments")->assertForbidden();

        $this->postJson("/api/v1/providers/{$context['provider']}/appointments/{$context['appointment']}/approve", [])
            ->assertForbidden();

        $this->postJson("/api/v1/providers/{$context['provider']}/obligations/{$context['obligation']}/payments", [
            'amount_minor' => 25000,
            'method' => 'cash',
        ], ['Idempotency-Key' => 'cap-1'])->assertForbidden();

        // Nothing was written.
        $this->assertSame('pending_approval', DB::table('appointments')->where('id', $context['appointment'])->value('status'));
        $this->assertSame(0, DB::table('payment_transactions')->count());
    }

    public function test_a_doctor_cannot_approve_without_the_operations_capability(): void
    {
        $context = $this->context();
        $doctorUser = $this->memberWithRole($context['provider'], 'doctor');
        $this->authenticate($doctorUser);

        $this->postJson("/api/v1/providers/{$context['provider']}/appointments/{$context['appointment']}/approve", [])
            ->assertForbidden();
    }

    public function test_the_finance_capability_takes_money_but_does_not_move_appointments(): void
    {
        $context = $this->context();
        $cashier = $this->memberWithRole($context['provider'], 'booking_employee', ['finance']);
        $this->authenticate($cashier);

        $this->postJson("/api/v1/providers/{$context['provider']}/obligations/{$context['obligation']}/payments", [
            'amount_minor' => 25000,
            'method' => 'cash',
        ], ['Idempotency-Key' => 'cap-2'])->assertCreated();

        $this->postJson("/api/v1/providers/{$context['provider']}/appointments/{$context['appointment']}/approve", [])
            ->assertForbidden();
    }

    public function test_the_operations_capability_moves_appointments_but_not_money(): void
    {
        $context = $this->context();
        $desk = $this->memberWithRole($context['provider'], 'booking_employee', ['operations']);
        $this->authenticate($desk);

        $this->postJson("/api/v1/providers/{$context['provider']}/appointments/{$context['appointment']}/approve", [])
            ->assertOk()
            ->assertJsonPath('status', 'confirmed');

        $this->postJson("/api/v1/providers/{$context['provider']}/obligations/{$context['obligation']}/payments", [
            'amount_minor' => 25000,
            'method' => 'cash',
        ], ['Idempotency-Key' => 'cap-3'])->assertForbidden();
    }

    public function test_the_supervisor_holds_everything(): void
    {
        $context = $this->context();
        $this->authenticate($this->memberWithRole($context['provider'], 'provider_supervisor'));

        $this->getJson("/api/v1/providers/{$context['provider']}/appointments")->assertOk();

        $this->postJson("/api/v1/providers/{$context['provider']}/appointments/{$context['appointment']}/approve", [])
            ->assertOk();

        $this->postJson("/api/v1/providers/{$context['provider']}/obligations/{$context['obligation']}/payments", [
            'amount_minor' => 25000,
            'method' => 'cash',
        ], ['Idempotency-Key' => 'cap-4'])->assertCreated();
    }

    /**
     * @param  array<int, string>  $capabilities
     */
    private function memberWithRole(string $providerId, string $role, array $capabilities = []): string
    {
        $userId = $this->makeUser();
        $membershipId = $this->makeMembership($providerId, $userId);

        DB::table('provider_role_assignments')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $providerId,
            'membership_id' => $membershipId,
            'role' => $role,
            'status' => 'active',
            'starts_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach ($capabilities as $capability) {
            DB::table('provider_capability_assignments')->insert([
                'id' => (string) Str::uuid(),
                'provider_id' => $providerId,
                'membership_id' => $membershipId,
                'capability' => $capability,
                'status' => 'active',
                'starts_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return $userId;
    }

    /**
     * @return array{provider: string, appointment: string, obligation: string}
     */
    private function context(): array
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $service = $this->makeService($provider);
        $doctor = $this->makeDoctorProfile();
        $offering = $this->makeOffering($provider, $branch, $doctor, $service);
        DB::table('doctor_service_branches')->where('id', $offering)->update(['booking_mode' => 'approval']);

        $patient = $this->makePatient();
        $appointment = $this->makeAppointment($provider, $branch, $offering, $doctor, $patient, null);
        DB::table('appointments')->where('id', $appointment)->update(['status' => 'pending_approval']);

        $obligation = (string) Str::uuid();
        DB::table('payment_obligations')->insert([
            'id' => $obligation,
            'provider_id' => $provider,
            'appointment_id' => $appointment,
            'amount_minor' => 25000,
            'currency' => 'EGP',
            'collection_policy' => 'pay_at_clinic',
            'price_minor' => 25000,
            'state' => 'unpaid',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return ['provider' => $provider, 'appointment' => $appointment, 'obligation' => $obligation];
    }

    private function authenticate(string $userId): void
    {
        $user = User::query()->findOrFail($userId);

        $this->app['auth']->forgetGuards();

        $this->withToken((string) $user->createToken('capability-test')->plainTextToken);
    }
}
