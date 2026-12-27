<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Booking\BookingService;
use App\Booking\RescheduleRequests;
use App\Models\User;
use Carbon\CarbonImmutable;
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

    public function test_a_hour_the_doctor_is_already_booked_for_is_not_offered_under_another_service(): void
    {
        $context = $this->context();
        $this->actingAsMember($context);

        // The doctor is with a patient at 09:00 under another service. The second
        // service still holds an open row for that hour, but the doctor is one person:
        // the API must not offer it, and the booking path would refuse it anyway.
        $otherService = $this->makeService($context['provider'], 'FOLLOWUP');
        $otherOffering = $this->makeOffering($context['provider'], $context['branch'], $context['doctor'], $otherService);
        $otherSchedule = $this->makeSchedule($context['provider'], $otherOffering, 1);
        DB::table('doctor_schedule_rules')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $context['provider'],
            'schedule_id' => $otherSchedule,
            'weekday' => CarbonImmutable::parse('2027-06-01', 'Africa/Cairo')->dayOfWeek,
            'local_start' => '09:00:00',
            'local_end' => '17:00:00',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $otherSlot = $this->makeSlot($context['provider'], $context['branch'], $otherOffering, 1, '2027-06-01 09:00:00');

        $taken = $this->makeAppointment(
            $context['provider'],
            $context['branch'],
            $context['offering'],
            $context['doctor'],
            $this->makePatient(),
            $context['slot'],
            '2027-06-01 09:00:00',
            '2027-06-01 09:30:00',
        );

        DB::table('doctor_occupancy_blocks')->insert([
            'id' => (string) Str::uuid(),
            'doctor_profile_id' => $context['doctor'],
            'provider_id' => $context['provider'],
            'appointment_id' => $taken,
            'occupied_start' => '2027-06-01 09:00:00',
            'occupied_end' => '2027-06-01 09:30:00',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->getJson('/api/v1/providers/'.$context['provider'].'/availability?'.http_build_query([
            'offering_id' => $otherOffering,
            'from' => '2027-06-01',
            'to' => '2027-06-01',
        ]));

        $response->assertOk();
        $response->assertJsonCount(0, 'slots');
        $response->assertJsonPath('unavailable_slots.0.state', 'unavailable');
        $response->assertJsonPath('unavailable_slots.0.reason', 'doctor_busy');

        // The answer names the reason on the slot itself, not on a page: a patient cannot
        // pick this hour and then be refused at the desk.
        $states = collect((array) $response->json('unavailable_slots'))->keyBy('id');
        $this->assertSame('unavailable', $states[$otherSlot]['state']);
        $this->assertSame('doctor_busy', $states[$otherSlot]['reason']);
    }

    public function test_a_day_the_doctor_capped_is_not_offered_once_the_cap_is_reached(): void
    {
        $context = $this->context();
        $this->actingAsMember($context);

        // One visit a day, and that one is already booked: the day has no room left.
        DB::table('doctor_profiles')->where('id', $context['doctor'])->update(['daily_appointment_limit' => 1]);

        $bookedSlot = $this->makeSlot($context['provider'], $context['branch'], $context['offering'], 1, '2027-06-01 10:00:00');
        $patient = $this->makePatient();
        $this->makeAppointment($context['provider'], $context['branch'], $context['offering'], $context['doctor'], $patient, $bookedSlot, '2027-06-01 10:00:00', '2027-06-01 10:30:00');

        $response = $this->getJson('/api/v1/providers/'.$context['provider'].'/availability?'.http_build_query([
            'offering_id' => $context['offering'],
            'from' => '2027-06-01',
            'to' => '2027-06-01',
        ]));

        $response->assertOk();
        $response->assertJsonCount(0, 'slots');
    }

    public function test_every_slot_answers_with_its_state_and_the_reason_it_cannot_be_taken(): void
    {
        $context = $this->context();
        $this->actingAsMember($context);

        // One hour is taken by a patient, one is outside the published week, and the
        // fixture's own 09:00 is free. Each must answer with its own state, not with a
        // single "not available".
        $bookedSlot = $this->makeSlot($context['provider'], $context['branch'], $context['offering'], 1, '2027-06-01 10:00:00');
        $this->makeAppointment(
            $context['provider'],
            $context['branch'],
            $context['offering'],
            $context['doctor'],
            $this->makePatient(),
            $bookedSlot,
            '2027-06-01 10:00:00',
            '2027-06-01 10:30:00',
        );

        // 18:00 UTC is inside the day the request asks for, and outside the 09:00-17:00
        // week the doctor published.
        $outsideSlot = $this->makeSlot($context['provider'], $context['branch'], $context['offering'], 1, '2027-06-01 18:00:00');

        $response = $this->getJson('/api/v1/providers/'.$context['provider'].'/availability?'.http_build_query([
            'offering_id' => $context['offering'],
            'from' => '2027-06-01',
            'to' => '2027-06-01',
        ]));

        $response->assertOk();

        // The bookable answer keeps its shape, and now says so in words.
        $response->assertJsonCount(1, 'slots');
        $response->assertJsonPath('slots.0.id', $context['slot']);
        $response->assertJsonPath('slots.0.state', 'available');
        $response->assertJsonPath('slots.0.reason', null);

        // The rest are answered, not hidden: a booked hour and an hour the doctor does
        // not work are different states with different reasons.
        $response->assertJsonCount(2, 'unavailable_slots');

        $states = collect((array) $response->json('unavailable_slots'))->keyBy('id');

        $this->assertSame('booked', $states[$bookedSlot]['state']);
        $this->assertNull($states[$bookedSlot]['reason']);

        $this->assertSame('unavailable', $states[$outsideSlot]['state']);
        $this->assertSame('outside_schedule', $states[$outsideSlot]['reason']);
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

        // Someone already holds the slot.
        (app(BookingService::class))->book(
            $context['provider'], $context['slot'], $this->makePatient(), $this->makeUser(), 'key-seed'
        );

        $conflict = $this->postJson('/api/v1/appointments', [
            'slot_id' => $context['slot'],
            'patient_id' => $context['patient'],
        ], ['Idempotency-Key' => 'key-api-4']);

        $conflict->assertStatus(409);
        $this->assertContains($conflict->json('reason'), ['slot_not_open', 'slot_already_reserved']);
    }

    public function test_a_patients_own_hold_is_their_booking_not_someone_elses(): void
    {
        $context = $this->context();
        $this->actingAsPatient($context);

        $first = $this->postJson('/api/v1/appointments', [
            'slot_id' => $context['slot'],
            'patient_id' => $context['patient'],
        ], ['Idempotency-Key' => 'key-own-hold-1']);

        $first->assertCreated();

        // The same patient presses confirm again with a fresh key: the slot carries
        // their own hold, and the answer is the visit it already made, not a refusal
        // that reads as somebody else having taken the time.
        $again = $this->postJson('/api/v1/appointments', [
            'slot_id' => $context['slot'],
            'patient_id' => $context['patient'],
        ], ['Idempotency-Key' => 'key-own-hold-2']);

        $again->assertOk();
        $this->assertSame($first->json('appointment_id'), $again->json('appointment_id'));
        $this->assertSame($first->json('booking_reference'), $again->json('booking_reference'));

        $this->assertSame(
            1,
            DB::table('appointments')->where('slot_id', $context['slot'])->count(),
            'a second press must not write a second visit'
        );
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

        $appointmentId = (app(BookingService::class))->book(
            $context['provider'], $context['slot'], $context['patient'], $this->makeUser(), 'key-seed'
        )->appointmentId;

        // A stranger with a valid token, and no membership in the provider.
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

        (app(BookingService::class))->book(
            $context['provider'], $taken, $this->makePatient(), $this->makeUser(), 'key-seed'
        );

        // A slot someone else holds is refused, and nothing moves.
        $this->postJson('/api/v1/appointments/'.$appointmentId.'/reschedule', ['slot_id' => $taken])
            ->assertStatus(409);

        // A free slot is a request, not a move: the visit stays where it is until the
        // centre agrees, and the patient's own id is the one that moves.
        $asked = $this->postJson('/api/v1/appointments/'.$appointmentId.'/reschedule', ['slot_id' => $free]);

        $asked->assertStatus(202);
        $asked->assertJsonPath('appointment.id', $appointmentId);

        app(RescheduleRequests::class)->approve(
            $context['provider'],
            (string) $asked->json('request.id'),
            $this->makeUser(),
        );

        $this->assertSame(
            (string) DB::table('appointment_slots')->where('id', $free)->value('starts_at'),
            (string) DB::table('appointments')->where('id', $appointmentId)->value('starts_at'),
        );
        $this->assertSame('held', (string) DB::table('appointment_slots')->where('id', $free)->value('status'));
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
        $response->assertJsonPath('schedules.0.rules.0.weekday', $context['weekday']);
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

        // The rule covers the weekday the fixture's slot actually falls on: a week that
        // does not describe its own slot is a week the availability answer must refuse.
        DB::table('doctor_schedule_rules')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $provider,
            'schedule_id' => $schedule,
            'weekday' => CarbonImmutable::parse('2027-06-01', 'Africa/Cairo')->dayOfWeek,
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
            'weekday' => CarbonImmutable::parse('2027-06-01', 'Africa/Cairo')->dayOfWeek,
            'member' => $this->makeUser(),
        ];
    }

    public function test_a_member_with_operations_does_not_book(): void
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $service = $this->makeService($provider);
        $doctor = $this->makeDoctorProfile();
        $offering = $this->makeOffering($provider, $branch, $doctor, $service);
        $slot = $this->makeSlot($provider, $branch, $offering, 1, '2027-11-02 09:00:00');
        $patient = $this->makePatient();

        // The desk works the day with `operations`; booking is a different grant.
        $desk = $this->makeUser();
        $membership = $this->makeMembership($provider, $desk);
        $this->makeCapabilityGrant($provider, $membership, 'operations');
        $this->authenticate($desk);

        $response = $this->postJson('/api/v1/appointments', [
            'slot_id' => $slot,
            'patient_id' => $patient,
        ], ['Idempotency-Key' => 'desk-without-booking']);

        $this->assertSame(403, $response->status(), (string) json_encode($response->json()));
        $this->assertSame(0, DB::table('appointments')->count());
    }

    public function test_a_member_with_the_booking_grant_books_for_a_patient(): void
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $service = $this->makeService($provider);
        $doctor = $this->makeDoctorProfile();
        $offering = $this->makeOffering($provider, $branch, $doctor, $service);
        $slot = $this->makeSlot($provider, $branch, $offering, 1, '2027-11-03 09:00:00');
        $patient = $this->makePatient();

        // The phone line: the grant and nothing else.
        $callCenter = $this->makeUser();
        $membership = $this->makeMembership($provider, $callCenter);
        $this->makeCapabilityGrant($provider, $membership, 'booking');
        $this->authenticate($callCenter);

        $response = $this->postJson('/api/v1/appointments', [
            'slot_id' => $slot,
            'patient_id' => $patient,
        ], ['Idempotency-Key' => 'call-center-booking']);

        $this->assertSame(201, $response->status(), (string) json_encode($response->json()));
        $this->assertSame(1, DB::table('appointments')->count());
    }

    public function test_the_supervisor_books_by_role_and_the_desk_still_needs_the_grant(): void
    {
        $context = $this->context();

        $supervisor = $this->makeUser();
        $membership = $this->makeMembership($context['provider'], $supervisor);
        DB::table('provider_role_assignments')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $context['provider'],
            'membership_id' => $membership,
            'role' => 'provider_supervisor',
            'status' => 'active',
            'starts_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->authenticate($supervisor);

        // The owner's rule: the centre's manager books by role, the way they already
        // cancel and reschedule by role. Their own authority over their diary is the
        // role, not a capability somebody handed them.
        $booked = $this->postJson('/api/v1/appointments', [
            'slot_id' => $context['slot'],
            'patient_id' => $context['patient'],
        ], ['Idempotency-Key' => 'supervisor-books-by-role']);

        $this->assertSame(201, $booked->status(), (string) json_encode($booked->json()));

        // Everyone else is still held to the grant: the desk's operations is not booking.
        $desk = $this->makeUser();
        $deskMembership = $this->makeMembership($context['provider'], $desk);
        $this->makeCapabilityGrant($context['provider'], $deskMembership, 'operations');
        $this->authenticate($desk);

        // A slot of its own, so the refusal cannot be the earlier booking's slot being
        // taken: the answer asked for here is the authorisation's.
        $deskSlot = $this->makeSlot($context['provider'], $context['branch'], $context['offering'], 1, '2027-06-02 09:00:00');

        $this->postJson('/api/v1/appointments', [
            'slot_id' => $deskSlot,
            'patient_id' => $this->makePatient(),
        ], ['Idempotency-Key' => 'desk-without-booking'])->assertForbidden();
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
        // Two identities in one test: the resolved guard is cached on the application, so
        // it has to be forgotten before the next request or the second person would be
        // answered as the first one.
        $this->app['auth']->forgetGuards();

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
