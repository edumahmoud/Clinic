<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * A visit paid for in cash at the centre.
 *
 * The patient picks the slot and books; the money is owed, not taken. So the three
 * things that must hold are: the booking is confirmed at once with no gateway in the
 * way, the obligation is recorded as unpaid with cash as its method, and the visit
 * turns up in the patient's own list carrying that method back to the screen.
 */
final class CashBookingTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_a_cash_booking_is_confirmed_and_owes_the_money_at_the_desk(): void
    {
        $context = $this->context();
        $this->actingAsPatient($context);

        $response = $this->postJson(
            '/api/v1/appointments',
            ['slot_id' => $context['slot'], 'patient_id' => $context['patient']],
            ['Idempotency-Key' => 'cash-booking-1'],
        );

        $response->assertCreated();
        $response->assertJsonPath('status', 'confirmed');
        $response->assertJsonPath('payment_method', 'cash');
        $response->assertJsonPath('payment_status', 'unpaid');

        $appointmentId = (string) $response->json('appointment_id');

        $obligation = DB::table('payment_obligations')->where('appointment_id', $appointmentId)->first();

        $this->assertNotNull($obligation, 'A confirmed visit must carry what it costs.');
        $this->assertSame('cash', (string) $obligation->payment_method);
        $this->assertSame('unpaid', (string) $obligation->state);
        $this->assertSame(25000, (int) $obligation->amount_minor);
    }

    public function test_the_patients_own_list_says_the_visit_is_paid_at_the_centre(): void
    {
        $context = $this->context();
        $this->actingAsPatient($context);

        $created = $this->postJson(
            '/api/v1/appointments',
            ['slot_id' => $context['slot'], 'patient_id' => $context['patient']],
            ['Idempotency-Key' => 'cash-booking-2'],
        )->assertCreated();

        $appointmentId = (string) $created->json('appointment_id');

        $list = $this->getJson('/api/v1/me/appointments');

        $list->assertOk();
        $list->assertJsonPath('data.0.id', $appointmentId);
        $list->assertJsonPath('data.0.payment_method', 'cash');
        $list->assertJsonPath('data.0.payment_status', 'unpaid');
        $list->assertJsonPath('data.0.payment_note', __('app.payment_method.cash'));

        $single = $this->getJson('/api/v1/me/appointments/'.$appointmentId);

        $single->assertOk();
        $single->assertJsonPath('appointment.payment_method', 'cash');
        $single->assertJsonPath('appointment.payment_note', __('app.payment_method.cash'));
    }

    /**
     * @return array{provider: string, branch: string, doctor: string, offering: string, slot: string, patient: string}
     */
    private function context(): array
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $service = $this->makeService($provider);
        $doctor = $this->makeDoctorProfile();
        $offering = $this->makeOffering($provider, $branch, $doctor, $service);
        // A slot far enough ahead that the patient's upcoming list holds it.
        $slot = $this->makeSlot($provider, $branch, $offering, 1, '2027-06-01 09:00:00');

        return [
            'provider' => $provider,
            'branch' => $branch,
            'doctor' => $doctor,
            'offering' => $offering,
            'slot' => $slot,
            'patient' => $this->makePatient(),
        ];
    }

    /**
     * @param  array<string, string>  $context
     */
    private function actingAsPatient(array &$context): void
    {
        $userId = $this->makeUser();
        DB::table('patients')->where('id', $context['patient'])->update(['user_id' => $userId]);

        $user = User::query()->findOrFail($userId);
        $this->withToken((string) $user->createToken('cash-booking-test')->plainTextToken);
    }
}
