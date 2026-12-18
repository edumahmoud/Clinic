<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Booking\BookingService;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * The rest of the appointment lifecycle over HTTP: the patient's own lists, the
 * provider's operational list, and the staff transitions.
 *
 * The transition tests are about the state machine: what it allows, what it
 * refuses, and who is allowed to ask at all.
 */
final class AppointmentLifecycleApiTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_a_patient_lists_only_their_own_appointments(): void
    {
        $context = $this->context();
        $mine = $this->book($context, $context['slot'], $context['patient']);
        $this->book($context, $this->makeSlot($context['provider'], $context['branch'], $context['offering'], 1, '2027-07-02 09:00:00'), $this->makePatient());

        $this->actingAsPatient($context);

        $response = $this->getJson('/api/v1/me/appointments');

        $response->assertOk();
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.id', $mine);
        $response->assertJsonPath('meta.total', 1);
    }

    public function test_a_patient_reads_their_own_appointment_and_not_someone_elses(): void
    {
        $context = $this->context();
        $mine = $this->book($context, $context['slot'], $context['patient']);
        $theirs = $this->book(
            $context,
            $this->makeSlot($context['provider'], $context['branch'], $context['offering'], 1, '2027-07-03 09:00:00'),
            $this->makePatient(),
        );

        $this->actingAsPatient($context);

        $this->getJson('/api/v1/me/appointments/'.$mine)->assertOk()->assertJsonPath('appointment.id', $mine);
        $this->getJson('/api/v1/me/appointments/'.$theirs)->assertNotFound();
    }

    public function test_the_provider_appointment_list_is_closed_to_patients(): void
    {
        $context = $this->context();
        $this->actingAsPatient($context);

        $this->getJson('/api/v1/providers/'.$context['provider'].'/appointments')->assertForbidden();
    }

    public function test_staff_list_appointments_with_a_status_filter(): void
    {
        $context = $this->context('approval');
        $this->book($context, $context['slot'], $context['patient']);
        $this->book(
            $context,
            $this->makeSlot($context['provider'], $context['branch'], $context['offering'], 1, '2027-07-04 09:00:00'),
            $this->makePatient(),
        );

        $this->actingAsMember($context);

        $all = $this->getJson('/api/v1/providers/'.$context['provider'].'/appointments');
        $all->assertOk();
        $all->assertJsonPath('meta.total', 2);

        $filtered = $this->getJson('/api/v1/providers/'.$context['provider'].'/appointments?status=confirmed');
        $filtered->assertOk();
        $filtered->assertJsonPath('meta.total', 0);
    }

    public function test_staff_approve_a_pending_appointment(): void
    {
        $context = $this->context('approval');
        $appointmentId = $this->book($context, $context['slot'], $context['patient']);

        $this->assertSame('pending_approval', DB::table('appointments')->where('id', $appointmentId)->value('status'));

        $this->actingAsMember($context);

        $response = $this->postJson('/api/v1/providers/'.$context['provider'].'/appointments/'.$appointmentId.'/approve');

        $response->assertOk();
        $response->assertJsonPath('status', 'confirmed');
        $this->assertSame('confirmed', DB::table('appointments')->where('id', $appointmentId)->value('status'));

        $reservation = (array) DB::table('appointment_reservations')->where('appointment_id', $appointmentId)->first();
        $this->assertSame('confirmed', $reservation['state']);
        $this->assertNull($reservation['expires_at']);

        $history = (array) DB::table('appointment_status_history')
            ->where('appointment_id', $appointmentId)
            ->where('to_status', 'confirmed')
            ->first();
        $this->assertSame('pending_approval', $history['from_status']);
        $this->assertSame('provider', $history['actor_role']);
    }

    public function test_an_illegal_transition_is_a_conflict(): void
    {
        $context = $this->context();
        $appointmentId = $this->book($context, $context['slot'], $context['patient']);

        $this->actingAsMember($context);

        // A confirmed appointment has nothing to approve.
        $response = $this->postJson('/api/v1/providers/'.$context['provider'].'/appointments/'.$appointmentId.'/approve');

        $response->assertStatus(409);
        $response->assertJsonPath('reason', 'transition_not_allowed');
        $this->assertSame('confirmed', DB::table('appointments')->where('id', $appointmentId)->value('status'));
    }

    public function test_reject_releases_the_slot_and_needs_a_reason(): void
    {
        $context = $this->context('approval');
        $appointmentId = $this->book($context, $context['slot'], $context['patient']);
        $this->actingAsMember($context);

        $this->postJson('/api/v1/providers/'.$context['provider'].'/appointments/'.$appointmentId.'/reject')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('reason');

        $rejected = $this->postJson(
            '/api/v1/providers/'.$context['provider'].'/appointments/'.$appointmentId.'/reject',
            ['reason' => 'doctor unavailable']
        );

        $rejected->assertOk();
        $rejected->assertJsonPath('status', 'rejected');
        $this->assertSame('open', DB::table('appointment_slots')->where('id', $context['slot'])->value('status'));
        $this->assertSame(
            'released',
            DB::table('appointment_reservations')->where('appointment_id', $appointmentId)->value('state')
        );
    }

    public function test_a_patient_cannot_check_in_their_own_appointment(): void
    {
        $context = $this->context();
        $appointmentId = $this->book($context, $context['slot'], $context['patient']);

        $this->actingAsPatient($context);

        $this->postJson('/api/v1/providers/'.$context['provider'].'/appointments/'.$appointmentId.'/check-in')
            ->assertForbidden();
    }

    public function test_a_member_of_another_provider_cannot_change_a_status(): void
    {
        $context = $this->context();
        $appointmentId = $this->book($context, $context['slot'], $context['patient']);

        $outsider = $this->makeUser();
        $this->makeMembership($this->makeProvider(), $outsider);
        $this->authenticate($outsider);

        $this->postJson('/api/v1/providers/'.$context['provider'].'/appointments/'.$appointmentId.'/check-in')
            ->assertForbidden();
    }

    public function test_check_in_then_start_then_complete(): void
    {
        $context = $this->context();
        $appointmentId = $this->book($context, $context['slot'], $context['patient']);
        $this->actingAsMember($context);

        $base = '/api/v1/providers/'.$context['provider'].'/appointments/'.$appointmentId;

        $this->postJson($base.'/check-in')->assertOk()->assertJsonPath('status', 'checked_in');

        // A visit cannot be completed before it starts.
        $this->postJson($base.'/complete')->assertStatus(409)->assertJsonPath('reason', 'transition_not_allowed');

        $this->postJson($base.'/start')->assertOk()->assertJsonPath('status', 'in_progress');
        $this->postJson($base.'/complete')->assertOk()->assertJsonPath('status', 'completed');

        $this->assertSame(
            'completed',
            DB::table('appointment_reservations')->where('appointment_id', $appointmentId)->value('state')
        );
        $this->assertSame(
            'completed',
            DB::table('doctor_occupancy_blocks')->where('appointment_id', $appointmentId)->value('status')
        );
        $this->assertSame(
            4,
            DB::table('appointment_status_history')->where('appointment_id', $appointmentId)->count()
        );
    }

    public function test_no_show_is_only_allowed_after_the_appointment_time(): void
    {
        $context = $this->context();
        $future = $this->book($context, $context['slot'], $context['patient']);
        $pastSlot = $this->makeSlot($context['provider'], $context['branch'], $context['offering'], 1, '2026-12-17 09:00:00');
        $past = $this->book($context, $pastSlot, $this->makePatient());

        $this->actingAsMember($context);

        $this->postJson('/api/v1/providers/'.$context['provider'].'/appointments/'.$future.'/no-show', ['reason' => 'did not arrive'])
            ->assertStatus(409)
            ->assertJsonPath('reason', 'no_show_too_early');

        $this->postJson('/api/v1/providers/'.$context['provider'].'/appointments/'.$past.'/no-show', ['reason' => 'did not arrive'])
            ->assertOk()
            ->assertJsonPath('status', 'no_show');
    }

    /**
     * @param  array<string, string>  $context
     */
    private function book(array $context, string $slotId, string $patientId): string
    {
        $result = (new BookingService)->book(
            $context['provider'],
            $slotId,
            $patientId,
            $context['member'],
            (string) Str::uuid(),
        );

        return (string) $result->appointmentId;
    }

    /**
     * @return array{provider: string, branch: string, doctor: string, offering: string, slot: string, patient: string, member: string}
     */
    private function context(string $bookingMode = 'instant'): array
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $service = $this->makeService($provider);
        $doctor = $this->makeDoctorProfile();

        $offering = (string) Str::uuid();
        DB::table('doctor_service_branches')->insert([
            'id' => $offering,
            'provider_id' => $provider,
            'branch_id' => $branch,
            'doctor_profile_id' => $doctor,
            'provider_service_id' => $service,
            'booking_mode' => $bookingMode,
            'duration_minutes' => 30,
            'price_minor' => 25000,
            'currency' => 'EGP',
            'collection_policy' => 'pay_at_clinic',
            'status' => 'active',
        ]);

        return [
            'provider' => $provider,
            'branch' => $branch,
            'doctor' => $doctor,
            'offering' => $offering,
            'slot' => $this->makeSlot($provider, $branch, $offering, 1, '2027-07-01 09:00:00'),
            'patient' => $this->makePatient(),
            'member' => $this->makeUser(),
        ];
    }

    /**
     * @param  array<string, string>  $context
     */
    private function actingAsMember(array $context): void
    {
        $membershipId = $this->makeMembership($context['provider'], $context['member']);
        $this->makeCapabilityGrant($context['provider'], $membershipId, 'operations');
        $this->authenticate($context['member']);
    }

    /**
     * @param  array<string, string>  $context
     */
    private function actingAsPatient(array &$context): void
    {
        $userId = $this->makeUser();
        DB::table('patients')->where('id', $context['patient'])->update(['user_id' => $userId]);
        $this->authenticate($userId);
    }

    private function authenticate(string $userId): void
    {
        $user = User::query()->findOrFail($userId);

        $this->withToken((string) $user->createToken('lifecycle-api-test')->plainTextToken);
    }
}
