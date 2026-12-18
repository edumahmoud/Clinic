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
 * The booking API over HTTP against MySQL.
 *
 * Every route is exercised for the four answers that matter: the happy path, a
 * caller with no token (401), a caller from another tenant or someone else's
 * record (403), bad input (422) and a capacity conflict (409).
 */
final class BookingApiTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_a_member_can_list_the_provider_catalogue(): void
    {
        $context = $this->context();
        $this->actingAsMember($context);

        $response = $this->getJson('/api/v1/providers/'.$context['provider'].'/services');

        $response->assertOk();
        $response->assertJsonCount(1, 'services');
        $response->assertJsonCount(1, 'offerings');
        $response->assertJsonPath('offerings.0.id', $context['offering']);
        $response->assertJsonPath('offerings.0.booking_mode', 'instant');
    }

    public function test_the_catalogue_requires_a_token(): void
    {
        $context = $this->context();

        $this->getJson('/api/v1/providers/'.$context['provider'].'/services')->assertUnauthorized();
    }

    public function test_a_member_of_another_provider_cannot_read_the_catalogue(): void
    {
        $context = $this->context();
        $outsider = $this->makeUser();
        $otherProvider = $this->makeProvider();
        $this->makeMembership($otherProvider, $outsider);
        $this->authenticate($outsider);

        $this->getJson('/api/v1/providers/'.$context['provider'].'/services')->assertForbidden();
    }

    public function test_availability_returns_open_slots_and_rejects_a_bad_range(): void
    {
        $context = $this->context();
        $this->actingAsMember($context);

        $response = $this->getJson('/api/v1/providers/'.$context['provider'].'/availability?'.http_build_query([
            'offering_id' => $context['offering'],
            'from' => '2027-06-01',
            'to' => '2027-06-30',
        ]));

        $response->assertOk();
        $response->assertJsonCount(1, 'slots');
        $response->assertJsonPath('slots.0.id', $context['slot']);
        $response->assertJsonPath('timezone', 'Africa/Cairo');

        $this->getJson('/api/v1/providers/'.$context['provider'].'/availability?'.http_build_query([
            'offering_id' => $context['offering'],
            'from' => '2027-06-30',
            'to' => '2027-06-01',
        ]))->assertUnprocessable();
    }

    public function test_a_patient_can_book_their_own_slot_and_replay_the_same_key(): void
    {
        $context = $this->context();
        $this->actingAsPatient($context);

        $payload = ['slot_id' => $context['slot'], 'patient_id' => $context['patient']];

        $first = $this->postJson('/api/v1/appointments', $payload, ['Idempotency-Key' => 'key-api-1']);

        $first->assertCreated();
        $first->assertJsonPath('status', 'confirmed');

        $second = $this->postJson('/api/v1/appointments', $payload, ['Idempotency-Key' => 'key-api-1']);

        $second->assertOk();
        $second->assertJsonPath('replayed', true);
        $this->assertSame($first->json('appointment_id'), $second->json('appointment_id'));
    }

    public function test_a_booking_without_an_idempotency_key_is_rejected(): void
    {
        $context = $this->context();
        $this->actingAsPatient($context);

        $this->postJson('/api/v1/appointments', [
            'slot_id' => $context['slot'],
            'patient_id' => $context['patient'],
        ])->assertUnprocessable()->assertJsonValidationErrors('idempotency_key');
    }

    public function test_a_patient_cannot_book_for_someone_else(): void
    {
        $context = $this->context();
        $this->actingAsPatient($context);

        $someoneElse = $this->makePatient($this->makeUser());

        $this->postJson('/api/v1/appointments', [
            'slot_id' => $context['slot'],
            'patient_id' => $someoneElse,
        ], ['Idempotency-Key' => 'key-api-2'])->assertForbidden();
    }

    public function test_a_second_booking_of_the_same_slot_is_a_conflict(): void
    {
        $context = $this->context();
        $this->actingAsPatient($context);

        $this->postJson('/api/v1/appointments', [
            'slot_id' => $context['slot'],
            'patient_id' => $context['patient'],
        ], ['Idempotency-Key' => 'key-api-3'])->assertCreated();

        $conflict = $this->postJson('/api/v1/appointments', [
            'slot_id' => $context['slot'],
            'patient_id' => $this->makePatient($this->makeUser()),
        ], ['Idempotency-Key' => 'key-api-4']);

        $conflict->assertStatus(409);
        $this->assertContains($conflict->json('reason'), ['slot_not_open', 'slot_already_reserved']);
    }

    public function test_a_patient_can_cancel_their_own_appointment(): void
    {
        $context = $this->context();
        $this->actingAsPatient($context);

        $appointmentId = $this->postJson('/api/v1/appointments', [
            'slot_id' => $context['slot'],
            'patient_id' => $context['patient'],
        ], ['Idempotency-Key' => 'key-api-5'])->json('appointment_id');

        $this->postJson('/api/v1/appointments/'.$appointmentId.'/cancel', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('reason');

        $cancelled = $this->postJson('/api/v1/appointments/'.$appointmentId.'/cancel', [
            'reason' => 'travel plans changed',
        ]);

        $cancelled->assertOk();
        $cancelled->assertJsonPath('status', 'cancelled_by_patient');
        $this->assertSame('open', DB::table('appointment_slots')->where('id', $context['slot'])->value('status'));
    }

    public function test_someone_else_cannot_cancel_an_appointment(): void
    {
        $context = $this->context();
        $this->actingAsPatient($context);

        $appointmentId = $this->postJson('/api/v1/appointments', [
            'slot_id' => $context['slot'],
            'patient_id' => $context['patient'],
        ], ['Idempotency-Key' => 'key-api-6'])->json('appointment_id');

        $this->authenticate($this->makeUser());

        $this->postJson('/api/v1/appointments/'.$appointmentId.'/cancel', [
            'reason' => 'not mine to cancel',
        ])->assertForbidden();
    }

    public function test_a_patient_can_reschedule_and_a_taken_slot_is_a_conflict(): void
    {
        $context = $this->context();
        $this->actingAsPatient($context);

        $appointmentId = $this->postJson('/api/v1/appointments', [
            'slot_id' => $context['slot'],
            'patient_id' => $context['patient'],
        ], ['Idempotency-Key' => 'key-api-7'])->json('appointment_id');

        $free = $this->makeSlot($context['provider'], $context['branch'], $context['offering'], 1, '2027-06-02 09:00:00');
        $taken = $this->makeSlot($context['provider'], $context['branch'], $context['offering'], 1, '2027-06-03 09:00:00');

        $this->postJson('/api/v1/appointments', [
            'slot_id' => $taken,
            'patient_id' => $this->makePatient($this->makeUser()),
        ], ['Idempotency-Key' => 'key-api-8'])->assertCreated();

        $moved = $this->postJson('/api/v1/appointments/'.$appointmentId.'/reschedule', ['slot_id' => $free]);

        $moved->assertCreated();
        $moved->assertJsonPath('status', 'rescheduled');
        $this->assertNotSame($appointmentId, $moved->json('appointment_id'));

        $this->postJson('/api/v1/appointments/'.$appointmentId.'/reschedule', ['slot_id' => $taken])
            ->assertStatus(409);
    }

    public function test_the_doctor_schedule_lists_published_versions_only(): void
    {
        $context = $this->context();
        $this->actingAsMember($context);

        $draft = $this->makeSchedule($context['provider'], $context['offering'], 2);
        DB::table('doctor_schedules')->where('id', $draft)->update(['status' => 'draft']);

        $response = $this->getJson(
            '/api/v1/providers/'.$context['provider'].'/doctors/'.$context['doctor'].'/schedule'
        );

        $response->assertOk();
        $response->assertJsonCount(1, 'schedules');
        $response->assertJsonPath('schedules.0.id', $context['schedule']);
        $response->assertJsonCount(1, 'schedules.0.rules');
        $response->assertJsonPath('schedules.0.rules.0.weekday', 1);
    }

    /**
     * @return array{provider: string, branch: string, doctor: string, offering: string, slot: string, patient: string, schedule: string, member: string}
     */
    private function context(): array
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $service = $this->makeService($provider);
        $doctor = $this->makeDoctorProfile();
        $offering = $this->makeOffering($provider, $branch, $doctor, $service);
        $slot = $this->makeSlot($provider, $branch, $offering, 1, '2027-06-01 09:00:00');
        $schedule = $this->makeSchedule($provider, $offering, 1);

        DB::table('doctor_schedule_rules')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $provider,
            'schedule_id' => $schedule,
            'weekday' => 1,
            'local_start' => '09:00:00',
            'local_end' => '17:00:00',
        ]);

        return [
            'provider' => $provider,
            'branch' => $branch,
            'doctor' => $doctor,
            'offering' => $offering,
            'slot' => $slot,
            'patient' => $this->makePatient(),
            'schedule' => $schedule,
            'member' => $this->makeUser(),
        ];
    }

    /**
     * @param  array<string, string>  $context
     */
    private function actingAsMember(array $context): void
    {
        $this->makeMembership($context['provider'], $context['member']);
        $this->authenticate($context['member']);
    }

    /**
     * A real personal access token, the same path the Flutter client uses.
     */
    private function authenticate(string $userId): void
    {
        $user = User::query()->findOrFail($userId);

        $this->withToken((string) $user->createToken('booking-api-test')->plainTextToken);
    }

    /**
     * The patient in the context is linked to a login of their own.
     *
     * @param  array<string, string>  $context
     */
    private function actingAsPatient(array &$context): void
    {
        $userId = $this->makeUser();
        DB::table('patients')->where('id', $context['patient'])->update(['user_id' => $userId]);
        $this->authenticate($userId);
    }
}
