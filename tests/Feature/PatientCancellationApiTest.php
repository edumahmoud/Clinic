<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Booking\AppointmentHistory;
use App\Booking\BookingService;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * The patient's own cancellation: outside the six-hour window it cancels through the
 * state machine, inside it the visit is cancelled and marked late, and another patient's
 * visit is never theirs to cancel.
 */
final class PatientCancellationApiTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_a_visit_beyond_the_window_is_cancelled(): void
    {
        [$user, $appointment] = $this->visit(20);

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/me/appointments/'.$appointment.'/cancel')
            ->assertOk()
            ->assertJsonPath('status', 'cancelled_by_patient');

        $this->assertSame('cancelled_by_patient', (string) DB::table('appointments')->where('id', $appointment)->value('status'));
    }

    public function test_a_visit_inside_six_hours_is_cancelled_and_marked_late(): void
    {
        [$user, $appointment] = $this->visit(3);
        $provider = (string) DB::table('appointments')->where('id', $appointment)->value('provider_id');
        $obligation = $this->obligation($provider, $appointment, 'unpaid');

        // Refusing it would lose the slot in silence: the patient walks away and nobody
        // knows. It goes through, is recorded as late, and what was owed is voided.
        $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/me/appointments/'.$appointment.'/cancel')
            ->assertOk()
            ->assertJsonPath('status', 'cancelled_by_patient');

        $row = DB::table('appointments')->where('id', $appointment)->first(['status', 'late_cancelled_at']);

        $this->assertSame('cancelled_by_patient', (string) $row->status);
        $this->assertNotNull($row->late_cancelled_at);
        $this->assertSame('void', (string) DB::table('payment_obligations')->where('id', $obligation)->value('state'));
    }

    public function test_a_visit_beyond_the_window_is_not_marked_late(): void
    {
        [$user, $appointment] = $this->visit(20);

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/me/appointments/'.$appointment.'/cancel')
            ->assertOk();

        $this->assertNull(DB::table('appointments')->where('id', $appointment)->value('late_cancelled_at'));
    }

    public function test_a_visit_the_patient_has_arrived_for_is_not_theirs_to_cancel(): void
    {
        [$user, $appointment] = $this->visit(20);
        DB::table('appointments')->where('id', $appointment)->update(['status' => 'checked_in']);

        // In the building, the visit belongs to the desk: the app stops offering the
        // button, and the server refuses the same call rather than only hiding it.
        $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/me/appointments/'.$appointment.'/cancel')
            ->assertStatus(409)
            ->assertJsonPath('reason', 'appointment_already_checked_in');

        $this->assertSame('checked_in', (string) DB::table('appointments')->where('id', $appointment)->value('status'));
    }

    public function test_the_desk_still_ends_a_visit_the_patient_has_arrived_for(): void
    {
        [$user, $appointment] = $this->visit(20);
        $provider = (string) DB::table('appointments')->where('id', $appointment)->value('provider_id');
        DB::table('appointments')->where('id', $appointment)->update(['status' => 'checked_in']);

        $result = app(BookingService::class)->cancel(
            $provider,
            $appointment,
            (string) $user->id,
            AppointmentHistory::PROVIDER,
            'desk_request',
        );

        $this->assertSame('cancelled_by_provider', $result->status);
    }

    public function test_another_patients_visit_is_not_found(): void
    {
        [, $appointment] = $this->visit(20);
        $stranger = User::query()->findOrFail($this->makeUser());

        $this->actingAs($stranger, 'sanctum')
            ->postJson('/api/v1/me/appointments/'.$appointment.'/cancel')
            ->assertStatus(404);
    }

    public function test_cancelling_voids_what_the_patient_still_owes(): void
    {
        [$user, $appointment] = $this->visit(20);
        $provider = (string) DB::table('appointments')->where('id', $appointment)->value('provider_id');
        $obligation = $this->obligation($provider, $appointment, 'unpaid');

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/me/appointments/'.$appointment.'/cancel')
            ->assertOk();

        $this->assertSame('void', (string) DB::table('payment_obligations')->where('id', $obligation)->value('state'));
    }

    public function test_money_already_paid_is_left_on_the_obligation_for_the_refund_desk(): void
    {
        [$user, $appointment] = $this->visit(20);
        $provider = (string) DB::table('appointments')->where('id', $appointment)->value('provider_id');
        $obligation = $this->obligation($provider, $appointment, 'paid');

        DB::table('payment_transactions')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $provider,
            'obligation_id' => $obligation,
            'type' => 'payment',
            'amount_minor' => 25000,
            'currency' => 'EGP',
            'method' => 'cash',
            'occurred_at' => now(),
            'idempotency_key_hash' => hash('sha256', (string) Str::uuid()),
            'created_at' => now(),
        ]);

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/me/appointments/'.$appointment.'/cancel')
            ->assertOk();

        $this->assertSame('paid', (string) DB::table('payment_obligations')->where('id', $obligation)->value('state'));
    }

    private function obligation(string $providerId, string $appointmentId, string $state): string
    {
        $id = (string) Str::uuid();

        DB::table('payment_obligations')->insert([
            'id' => $id,
            'provider_id' => $providerId,
            'appointment_id' => $appointmentId,
            'amount_minor' => 25000,
            'price_minor' => 25000,
            'currency' => 'EGP',
            'state' => $state,
            'collection_policy' => 'pay_at_desk',
            'payment_method' => 'cash',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $id;
    }

    /** @return array{0: User, 1: string} */
    private function visit(int $hoursAhead): array
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $userId = $this->makeUser();
        $patient = $this->makePatient($userId);
        $doctor = $this->makeDoctorProfile($this->makeUser());
        $service = $this->makeService($provider);
        $offering = $this->makeOffering($provider, $branch, $doctor, $service);

        $starts = CarbonImmutable::now('UTC')->addHours($hoursAhead);

        $appointment = $this->makeAppointment(
            $provider,
            $branch,
            $offering,
            $doctor,
            $patient,
            null,
            $starts->format('Y-m-d H:i:s'),
            $starts->addMinutes(30)->format('Y-m-d H:i:s'),
        );

        return [User::query()->findOrFail($userId), $appointment];
    }
}
