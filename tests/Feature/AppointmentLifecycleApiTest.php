<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Booking\AppointmentHistory;
use App\Booking\BookingService;
use App\Booking\RescheduleRequests;
use App\Models\User;
use App\Payments\ObligationService;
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
        $context = $this->context();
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
        $filtered->assertJsonPath('meta.total', 2);

        $other = $this->getJson('/api/v1/providers/'.$context['provider'].'/appointments?status=completed');
        $other->assertOk();
        $other->assertJsonPath('meta.total', 0);
    }

    public function test_approval_is_no_longer_an_available_action(): void
    {
        $context = $this->context();
        $appointmentId = $this->book($context, $context['slot'], $context['patient']);

        // A booking is confirmed on the spot: there is nothing to approve.
        $this->assertSame('confirmed', DB::table('appointments')->where('id', $appointmentId)->value('status'));

        $this->actingAsMember($context);

        $this->postJson('/api/v1/providers/'.$context['provider'].'/appointments/'.$appointmentId.'/approve')
            ->assertNotFound();

        $this->postJson('/api/v1/providers/'.$context['provider'].'/appointments/'.$appointmentId.'/reject', ['reason' => 'x'])
            ->assertNotFound();

        $this->assertSame('confirmed', DB::table('appointments')->where('id', $appointmentId)->value('status'));
    }

    public function test_an_illegal_transition_is_a_conflict(): void
    {
        $context = $this->context();
        $appointmentId = $this->book($context, $context['slot'], $context['patient']);

        // The visit's own doctor asks for a completion that the state machine refuses; the
        // refusal under test is the transition's, not the caller's.
        $this->actingAsDoctor($context);

        // A confirmed appointment cannot be completed before it starts.
        $response = $this->postJson('/api/v1/providers/'.$context['provider'].'/appointments/'.$appointmentId.'/complete');

        $response->assertStatus(409);
        $response->assertJsonPath('reason', 'transition_not_allowed');
        $this->assertSame('confirmed', DB::table('appointments')->where('id', $appointmentId)->value('status'));
    }

    public function test_cancelling_releases_the_slot_and_needs_a_reason(): void
    {
        $context = $this->context();
        $appointmentId = $this->book($context, $context['slot'], $context['patient']);
        $this->actingAsMember($context);

        $path = '/api/v1/appointments/'.$appointmentId.'/cancel';

        $this->postJson($path)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('reason');

        $cancelled = $this->postJson($path, ['reason' => 'doctor unavailable']);

        $cancelled->assertOk();
        $this->assertSame('open', DB::table('appointment_slots')->where('id', $context['slot'])->value('status'));
        $this->assertSame(
            'released',
            DB::table('appointment_reservations')->where('appointment_id', $appointmentId)->value('state')
        );
    }

    public function test_the_day_list_says_when_the_patient_arrived_and_when_the_doctor_began(): void
    {
        $context = $this->context();
        $appointmentId = $this->book($context, $context['slot'], $context['patient']);
        $this->actingAsMember($context);

        // Before anyone arrives the row says nothing about arrival.
        $row = collect((array) $this->getJson('/api/v1/providers/'.$context['provider'].'/appointments?from=2027-07-01&to=2027-07-01')->assertOk()->json('data'))
            ->firstWhere('id', $appointmentId);

        $this->assertNotNull($row);
        $this->assertNull($row['checked_in_at']);

        $this->postJson('/api/v1/providers/'.$context['provider'].'/appointments/'.$appointmentId.'/check-in')->assertOk();

        $row = collect((array) $this->getJson('/api/v1/providers/'.$context['provider'].'/appointments?from=2027-07-01&to=2027-07-01')->assertOk()->json('data'))
            ->firstWhere('id', $appointmentId);

        // The arrival is on the row itself: the day list does not have to ask again.
        $this->assertNotNull($row['checked_in_at']);

        // The money comes first (G-06): the desk collects, then the doctor may start.
        (new ObligationService)->record(
            $context['provider'],
            $this->obligationFor($appointmentId),
            ObligationService::PAYMENT,
            25000,
            'cash',
            $context['member'],
            'cash-'.$appointmentId,
        );

        $this->actingAsDoctor($context);
        $this->postJson('/api/v1/providers/'.$context['provider'].'/appointments/'.$appointmentId.'/start')->assertOk();

        $row = collect((array) $this->getJson('/api/v1/providers/'.$context['provider'].'/appointments?from=2027-07-01&to=2027-07-01')->assertOk()->json('data'))
            ->firstWhere('id', $appointmentId);

        $this->assertNotNull($row['started_at']);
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

        // Arriving the patient is the desk's work; starting and completing the visit are
        // the visit's own doctor's, so the doctor is the one asking from here on.
        $this->actingAsDoctor($context);

        // A visit cannot be completed before it starts.
        $this->postJson($base.'/complete')->assertStatus(409)->assertJsonPath('reason', 'transition_not_allowed');

        // G-06 is collection first: the desk takes the money between arrival and the
        // doctor's start, and the visit does not move until it has.
        (new ObligationService)->record(
            $context['provider'],
            $this->obligationFor($appointmentId),
            ObligationService::PAYMENT,
            25000,
            'cash',
            $context['member'],
            'cash-'.$appointmentId,
        );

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

    public function test_the_owner_starts_and_finishes_a_visit_that_is_not_his(): void
    {
        $context = $this->context();
        $appointmentId = $this->book($context, $context['slot'], $context['patient']);
        $this->actingAsMember($context);

        $base = '/api/v1/providers/'.$context['provider'].'/appointments/'.$appointmentId;

        $this->postJson($base.'/check-in')->assertOk()->assertJsonPath('status', 'checked_in');

        // The desk arrives the patient and does not start the visit: that is the visit's
        // doctor's act, and a member holding operations and booking is not the doctor.
        $this->postJson($base.'/start')->assertForbidden()->assertJsonPath('reason', 'not_the_appointment_doctor');

        (new ObligationService)->record(
            $context['provider'],
            $this->obligationFor($appointmentId),
            ObligationService::PAYMENT,
            25000,
            'cash',
            $context['member'],
            'cash-'.$appointmentId,
        );

        // The centre's owner, holding the role and no capability at all, runs it.
        $owner = $this->makeUser();
        $membership = $this->makeMembership($context['provider'], $owner);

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

        $this->authenticate($owner);

        $this->postJson($base.'/start')->assertOk()->assertJsonPath('status', 'in_progress');
        $this->postJson($base.'/complete')->assertOk()->assertJsonPath('status', 'completed');

        // The history records the person who pressed it, not the doctor on the visit.
        $this->assertSame(1, DB::table('appointment_status_history')
            ->where('appointment_id', $appointmentId)
            ->where('actor_user_id', $owner)
            ->where('to_status', 'in_progress')
            ->count());
    }

    public function test_no_show_is_only_allowed_after_the_appointment_time(): void
    {
        $context = $this->context();
        $future = $this->book($context, $context['slot'], $context['patient']);
        // Booked in the past on purpose: booking a past slot is refused now, so the row is
        // written directly, which is what a visit that has already happened looks like.
        $pastPatient = $this->makePatient();
        $past = $this->makeAppointment(
            $context['provider'],
            $context['branch'],
            $context['offering'],
            $context['doctor'],
            $pastPatient,
            null,
            '2026-12-17 09:00:00',
            '2026-12-17 09:30:00',
        );

        $this->actingAsMember($context);

        $this->postJson('/api/v1/providers/'.$context['provider'].'/appointments/'.$future.'/no-show', ['reason' => 'did not arrive'])
            ->assertStatus(409)
            ->assertJsonPath('reason', 'no_show_too_early');

        $this->postJson('/api/v1/providers/'.$context['provider'].'/appointments/'.$past.'/no-show', ['reason' => 'did not arrive'])
            ->assertOk()
            ->assertJsonPath('status', 'no_show');
    }

    public function test_the_whole_chain_from_the_patients_booking_to_the_desk_collecting(): void
    {
        $context = $this->context();

        // 1. The patient books from the app: a booking, not a confirmation.
        $this->actingAsPatient($context);

        $booked = $this->postJson('/api/v1/appointments', [
            'slot_id' => $context['slot'],
            'patient_id' => $context['patient'],
        ], ['Idempotency-Key' => 'chain-1']);

        $booked->assertCreated();
        $visit = (string) $booked->json('appointment_id');

        $this->assertSame('booked', (string) DB::table('appointments')->where('id', $visit)->value('confirmation_state'));
        $this->assertSame('held', (string) DB::table('appointment_slots')->where('id', $context['slot'])->value('status'));

        // 2. The call centre rings and the patient says they are coming.
        $operator = $this->makeUser();
        $operatorMembership = $this->makeMembership($context['provider'], $operator);
        $this->makeCapabilityGrant($context['provider'], $operatorMembership, 'booking');
        $this->makeCapabilityGrant($context['provider'], $operatorMembership, 'calls');
        $this->authenticate($operator);

        $base = '/api/v1/providers/'.$context['provider'].'/appointments/'.$visit;

        $this->postJson($base.'/claim')->assertOk();
        $this->postJson($base.'/confirm-booking')
            ->assertOk()
            ->assertJsonPath('confirmation_state', 'confirmed');

        $this->assertSame('confirmed', (string) DB::table('appointments')->where('id', $visit)->value('confirmation_state'));
        $this->assertSame($operator, (string) DB::table('appointments')->where('id', $visit)->value('confirmation_owner_user_id'));

        // The row carries the holder's name and the moment they took it, on the list
        // the call centre itself reads.
        $list = $this->getJson('/api/v1/providers/'.$context['provider'].'/appointments?confirmation_owner=me')->assertOk();
        $row = collect((array) $list->json('data'))->firstWhere('id', $visit);

        $this->assertNotNull($row, 'the call the operator took is not in his own list');
        $this->assertSame($operator, (string) $row['confirmation_owner_user_id']);
        $this->assertSame('Fixture User', (string) $row['confirmation_owner_name']);
        $this->assertNotNull($row['confirmation_claimed_at']);

        // 3. That time no longer suits, and the call centre moves it.
        $newSlot = $this->makeSlot($context['provider'], $context['branch'], $context['offering'], 1, '2027-09-02 10:00:00');

        $moved = $this->postJson('/api/v1/providers/'.$context['provider'].'/appointments/'.$visit.'/reschedule', [
            'slot_id' => $newSlot,
        ]);

        $moved->assertCreated();
        $movedVisit = (string) $moved->json('appointment_id');

        $this->assertSame('open', (string) DB::table('appointment_slots')->where('id', $context['slot'])->value('status'));
        $this->assertSame('held', (string) DB::table('appointment_slots')->where('id', $newSlot)->value('status'));
        $this->assertSame('confirmed', (string) DB::table('appointments')->where('id', $movedVisit)->value('confirmation_state'));
        // The move is the visit's own: same id, same code, and it stays the visit the
        // patient is coming to rather than a replacement beside it.
        $this->assertSame($visit, $movedVisit);
        $this->assertSame('confirmed', (string) DB::table('appointments')->where('id', $visit)->value('status'));
        // The move's own row, not "the newest row": both rows of this visit land in the
        // same second, and the timestamps the driver writes carry no fraction to break
        // the tie with.
        $this->assertSame(
            'provider',
            (string) DB::table('appointment_status_history')
                ->where('appointment_id', $visit)
                ->whereNotNull('from_status')
                ->whereColumn('from_status', 'to_status')
                ->value('actor_role'),
        );

        // The released time can be taken again; the held one cannot.
        $this->postJson('/api/v1/appointments', [
            'slot_id' => $context['slot'],
            'patient_id' => $this->makePatient(),
        ], ['Idempotency-Key' => 'chain-2'])->assertCreated();

        $this->postJson('/api/v1/appointments', [
            'slot_id' => $newSlot,
            'patient_id' => $this->makePatient(),
        ], ['Idempotency-Key' => 'chain-3'])->assertStatus(409);

        // 4. Reception arrives the patient and takes the money.
        $this->actingAsMember($context);

        $this->postJson('/api/v1/providers/'.$context['provider'].'/appointments/'.$movedVisit.'/check-in')
            ->assertOk()
            ->assertJsonPath('status', 'checked_in');

        (new ObligationService)->record(
            $context['provider'],
            $this->obligationFor($movedVisit),
            ObligationService::PAYMENT,
            25000,
            'cash',
            $context['member'],
            'chain-cash-'.$movedVisit,
        );

        $this->assertSame('paid', (string) DB::table('payment_obligations')->where('appointment_id', $movedVisit)->value('state'));
        $this->assertSame('checked_in', (string) DB::table('appointments')->where('id', $movedVisit)->value('status'));
    }

    public function test_a_patients_own_move_never_makes_the_new_visit_confirmed(): void
    {
        $context = $this->context();

        $this->actingAsPatient($context);

        $booked = $this->postJson('/api/v1/appointments', [
            'slot_id' => $context['slot'],
            'patient_id' => $context['patient'],
        ], ['Idempotency-Key' => 'chain-4']);

        $booked->assertCreated();
        $visit = (string) $booked->json('appointment_id');

        $newSlot = $this->makeSlot($context['provider'], $context['branch'], $context['offering'], 1, '2027-09-03 10:00:00');

        // The app asks, the centre agrees, and only then does the visit move.
        $asked = $this->postJson('/api/v1/appointments/'.$visit.'/reschedule', ['slot_id' => $newSlot]);

        $asked->assertStatus(202);

        app(RescheduleRequests::class)->approve($context['provider'], (string) $asked->json('request.id'), $this->makeUser());

        $movedVisit = $visit;

        $this->assertSame('booked', (string) DB::table('appointments')->where('id', $movedVisit)->value('confirmation_state'));
        $this->assertNull(DB::table('appointments')->where('id', $movedVisit)->value('confirmation_owner_user_id'));
        $this->assertSame('open', (string) DB::table('appointment_slots')->where('id', $context['slot'])->value('status'));
        $this->assertSame('held', (string) DB::table('appointment_slots')->where('id', $newSlot)->value('status'));
    }

    public function test_the_desk_cannot_confirm_a_visit_without_the_booking_grant(): void
    {
        $context = $this->context();

        // Booked by the patient, so the visit is the call centre's to confirm.
        $this->actingAsPatient($context);
        $booked = $this->postJson('/api/v1/appointments', [
            'slot_id' => $context['slot'],
            'patient_id' => $context['patient'],
        ], ['Idempotency-Key' => 'chain-5'])->assertCreated();
        $visit = (string) $booked->json('appointment_id');

        $desk = $this->makeUser();
        $membership = $this->makeMembership($context['provider'], $desk);
        $this->makeCapabilityGrant($context['provider'], $membership, 'operations');
        $this->authenticate($desk);

        $this->postJson('/api/v1/providers/'.$context['provider'].'/appointments/'.$visit.'/claim')
            ->assertForbidden();
        $this->postJson('/api/v1/providers/'.$context['provider'].'/appointments/'.$visit.'/confirm-booking')
            ->assertForbidden();

        $this->assertSame('booked', (string) DB::table('appointments')->where('id', $visit)->value('confirmation_state'));
    }

    /**
     * The visit's own doctor, signed in.
     *
     * @param  array<string, string>  $context
     */
    private function actingAsDoctor(array $context): void
    {
        $userId = (string) DB::table('doctor_profiles')->where('id', $context['doctor'])->value('user_id');

        // A doctor at a centre is on its staff list: the provider surface is the staff's,
        // and the doctor's own decisions are made through it. The membership carries no
        // capability, so it grants nothing the desk holds - starting a visit is still the
        // visit's own doctor's.
        if (! DB::table('provider_memberships')->where('provider_id', $context['provider'])->where('user_id', $userId)->exists()) {
            $this->makeMembership($context['provider'], $userId);
        }

        $this->authenticate($userId);
    }

    private function obligationFor(string $appointmentId): string
    {
        return (string) DB::table('payment_obligations')->where('appointment_id', $appointmentId)->value('id');
    }

    /**
     * @param  array<string, string>  $context
     */
    private function book(array $context, string $slotId, string $patientId): string
    {
        $result = (app(BookingService::class))->book(
            $context['provider'],
            $slotId,
            $patientId,
            $context['member'],
            (string) Str::uuid(),
            'web',
            AppointmentHistory::PROVIDER,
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
        // Cancelling and rescheduling a booking belong to the grant that makes one:
        // the phone line moves what the phone line booked.
        $this->makeCapabilityGrant($context['provider'], $membershipId, 'booking');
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

        // The request guard caches the user it resolved, so switching accounts inside one
        // test needs the guards forgotten first - otherwise the desk that checked the
        // patient in is still the caller when the doctor asks to close the visit.
        $this->app['auth']->forgetGuards();

        $this->withToken((string) $user->createToken('lifecycle-api-test')->plainTextToken);
    }
}
