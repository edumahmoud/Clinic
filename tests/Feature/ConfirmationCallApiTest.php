<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Booking\AppointmentHistory;
use App\Booking\BookingService;
use App\Booking\RescheduleRequests;
use App\Models\User;
use App\Notifications\OutboxDispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * The confirmation call: booked, confirmed, not confirmed, cancelled.
 *
 * The rule the product settled: a booking keeps its slot closed until the call centre
 * decides, and the decision frees it. The yes keeps the time for the patient; «لم يرد»
 * ends the booking and puts the time back in the pool (owner, 2026-12-27), because nobody
 * is coming to a visit nobody answered for.
 */
final class ConfirmationCallApiTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_a_new_booking_is_booked_and_holds_its_slot(): void
    {
        $context = $this->context();

        $this->assertSame('booked', (string) DB::table('appointments')->where('id', $context['appointment'])->value('confirmation_state'));
        $this->assertSame('held', (string) DB::table('appointment_slots')->where('id', $context['slot'])->value('status'));
    }

    public function test_the_call_centre_confirms_and_the_slot_stays_closed(): void
    {
        $context = $this->context();
        $this->actingAsCallCenter($context);

        $response = $this->postJson('/api/v1/providers/'.$context['provider'].'/appointments/'.$context['appointment'].'/confirm-booking');

        $response->assertOk();
        $response->assertJsonPath('confirmation_state', 'confirmed');
        $response->assertJsonPath('previous', 'booked');
        $this->assertSame('held', (string) DB::table('appointment_slots')->where('id', $context['slot'])->value('status'));
        $this->assertSame(
            1,
            DB::table('provider_audit_log')->where('action', 'appointment.confirmation.confirmed')->count(),
        );
    }

    public function test_the_patient_is_told_the_visit_is_confirmed(): void
    {
        $context = $this->context();

        // The patient has an app account, so the message is theirs.
        $patientUser = $this->makeUser();
        DB::table('patients')->where('id', $context['patient'])->update(['user_id' => $patientUser]);

        $this->actingAsCallCenter($context);

        $this->postJson('/api/v1/providers/'.$context['provider'].'/appointments/'.$context['appointment'].'/confirm-booking')
            ->assertOk();

        $event = DB::table('outbox_events')->where('aggregate_id', $context['appointment'])->where('event_type', 'appointment.approved')->first();
        $this->assertNotNull($event, 'the call is recorded as the event a patient is told about');

        // The dispatcher runs after the commit; a test that wraps everything in one
        // transaction has to drain the event itself.
        app(OutboxDispatcher::class)->dispatchOne((string) $event->id);

        $notification = DB::table('notifications')->where('outbox_event_id', (string) $event->id)->first();
        $this->assertNotNull($notification);
        $this->assertSame($patientUser, (string) $notification->user_id);

        // The words name the visit and carry the reference a patient reads out at the door.
        $payload = json_decode((string) $event->payload, true);
        $this->assertSame('confirmed', $payload['status'] ?? null);
        $this->assertNotSame('', (string) ($payload['when'] ?? ''));
    }

    public function test_a_confirmation_for_a_patient_with_no_account_lands_on_the_visits_doctor(): void
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $service = $this->makeService($provider);
        // The doctor is the person the visit answers to, so the confirmation reaches him
        // when there is no patient account to tell.
        $doctorUser = $this->makeUser();
        $doctor = $this->makeDoctorProfile($doctorUser);
        $offering = $this->makeOffering($provider, $branch, $doctor, $service);
        $slot = $this->makeSlot($provider, $branch, $offering, 1, '2027-12-07 09:00:00');

        // No account: the number was taken over the phone and nobody ever signed up.
        $patient = $this->makePatient();
        DB::table('patients')->where('id', $patient)->update(['user_id' => null]);

        $appointment = $this->makeAppointment($provider, $branch, $offering, $doctor, $patient, $slot, '2027-12-07 09:00:00');
        $this->makeReservation($provider, $appointment, $slot, $patient, 'confirmed');
        DB::table('appointment_slots')->where('id', $slot)->update(['status' => 'held']);

        $supervisor = $this->makeUser();
        $membership = $this->makeMembership($provider, $supervisor);

        DB::table('provider_role_assignments')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $provider,
            'membership_id' => $membership,
            'role' => 'provider_supervisor',
            'status' => 'active',
            'starts_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $context = ['provider' => $provider, 'appointment' => $appointment];
        $this->actingAsCallCenter($context);

        $this->postJson('/api/v1/providers/'.$provider.'/appointments/'.$appointment.'/confirm-booking')->assertOk();

        $event = DB::table('outbox_events')->where('aggregate_id', $appointment)->where('event_type', 'appointment.approved')->first();
        $this->assertNotNull($event, 'a confirmation with nobody to tell is not dropped');

        $recipients = json_decode((string) $event->recipients, true);
        $this->assertContains($doctorUser, $recipients, 'the visit’s own doctor is told when the patient has no account');
        $this->assertNotContains($supervisor, $recipients, 'the manager’s inbox is his own work, not the centre’s activity');
    }

    public function test_not_confirmed_ends_the_booking_and_frees_the_slot(): void
    {
        $context = $this->context();
        $this->actingAsCallCenter($context);

        $this->postJson('/api/v1/providers/'.$context['provider'].'/appointments/'.$context['appointment'].'/not-confirmed')
            ->assertOk()
            ->assertJsonPath('confirmation_state', 'cancelled');

        // Nobody answered, so nobody is coming: the time goes back to the pool for
        // somebody else, and the visit leaves the lists.
        $this->assertSame('open', (string) DB::table('appointment_slots')->where('id', $context['slot'])->value('status'));
        $this->assertSame(
            'cancelled_by_provider',
            (string) DB::table('appointments')->where('id', $context['appointment'])->value('status'),
        );
        $this->assertSame(
            'released',
            (string) DB::table('appointment_reservations')->where('appointment_id', $context['appointment'])->value('state'),
        );
        $this->assertNotNull(
            DB::table('appointment_status_history')->where('appointment_id', $context['appointment'])->where('reason', 'no_answer')->first(),
            'the reason it ended is on the record',
        );
    }

    public function test_cancelling_from_the_call_centre_frees_the_slot(): void
    {
        $context = $this->context();
        $this->actingAsCallCenter($context);

        $this->postJson('/api/v1/appointments/'.$context['appointment'].'/cancel', ['reason' => 'patient cancelled on the phone'])
            ->assertOk();

        $this->assertSame('open', (string) DB::table('appointment_slots')->where('id', $context['slot'])->value('status'));
        $this->assertSame('cancelled', (string) DB::table('appointments')->where('id', $context['appointment'])->value('confirmation_state'));
        $this->assertSame('released', (string) DB::table('appointment_reservations')->where('appointment_id', $context['appointment'])->value('state'));
    }

    public function test_the_desk_cannot_make_the_call(): void
    {
        $context = $this->context();

        $desk = $this->makeUser();
        $membership = $this->makeMembership($context['provider'], $desk);
        $this->makeCapabilityGrant($context['provider'], $membership, 'operations');
        $this->authenticate($desk);

        $this->postJson('/api/v1/providers/'.$context['provider'].'/appointments/'.$context['appointment'].'/confirm-booking')
            ->assertForbidden();

        $this->assertSame('booked', (string) DB::table('appointments')->where('id', $context['appointment'])->value('confirmation_state'));
    }

    public function test_the_supervisor_makes_the_call_by_role(): void
    {
        // The rule this test used to assert - that the owner's role does not reach the
        // confirmation call - was reversed on purpose: he is the only person who
        // administers his centre, and a capability he cannot grant himself must not lock
        // him out of its daily work. A delegate is still held to the grant, which is the
        // test below this one.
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

        $base = '/api/v1/providers/'.$context['provider'].'/appointments/'.$context['appointment'];

        $this->postJson($base.'/claim')->assertOk();
        $this->postJson($base.'/confirm-booking')
            ->assertOk()
            ->assertJsonPath('confirmation_state', 'confirmed');

        $this->assertSame('confirmed', (string) DB::table('appointments')->where('id', $context['appointment'])->value('confirmation_state'));
    }

    public function test_the_day_list_carries_the_confirmation_state(): void
    {
        $context = $this->context();
        $this->actingAsCallCenter($context);

        $this->postJson('/api/v1/providers/'.$context['provider'].'/appointments/'.$context['appointment'].'/confirm-booking')->assertOk();

        $response = $this->getJson('/api/v1/providers/'.$context['provider'].'/appointments?confirmation_state=confirmed');

        $response->assertOk();
        $response->assertJsonPath('data.0.confirmation_state', 'confirmed');
    }

    public function test_a_second_employee_cannot_claim_the_call_the_first_one_took(): void
    {
        $context = $this->context();

        // Two employees of the same call centre, each holding the booking grant.
        $first = $this->makeCallCenterEmployee($context);
        $second = $this->makeCallCenterEmployee($context);

        $this->authenticate($first);
        $this->claim($context)->assertOk()->assertJsonPath('confirmation_claimed_by_me', true);

        // The row is the first employee's now: the second cannot claim it, and the row
        // keeps the owner that landed first.
        $this->authenticate($second);
        $this->claim($context)->assertStatus(409);
        $this->assertSame($first, (string) DB::table('appointments')->where('id', $context['appointment'])->value('confirmation_owner_user_id'));
    }

    public function test_a_second_employee_cannot_decide_a_visit_another_one_claimed(): void
    {
        $context = $this->context();
        $first = $this->makeCallCenterEmployee($context);
        $second = $this->makeCallCenterEmployee($context);

        $this->authenticate($first);
        $this->claim($context)->assertOk();

        // The second employee's screen was loaded before the first one pressed: their
        // decision is refused, and the row keeps the decision that landed first.
        $this->authenticate($second);
        $this->postJson('/api/v1/providers/'.$context['provider'].'/appointments/'.$context['appointment'].'/not-confirmed')
            ->assertStatus(409)
            ->assertJsonPath('reason', 'claimed_by_colleague');

        $this->assertSame(
            'booked',
            (string) DB::table('appointments')->where('id', $context['appointment'])->value('confirmation_state'),
        );
    }

    public function test_a_decision_needs_the_call_to_be_claimed_first(): void
    {
        $context = $this->context();
        $user = $this->makeCallCenterEmployee($context);
        $this->authenticate($user);

        $this->postJson('/api/v1/providers/'.$context['provider'].'/appointments/'.$context['appointment'].'/confirm-booking')
            ->assertStatus(409);

        $this->assertSame(
            'booked',
            (string) DB::table('appointments')->where('id', $context['appointment'])->value('confirmation_state'),
        );
    }

    public function test_the_list_keeps_another_employees_claimed_calls_out_of_my_list(): void
    {
        $context = $this->context();
        $first = $this->makeCallCenterEmployee($context);
        $second = $this->makeCallCenterEmployee($context);

        $this->authenticate($first);
        $this->claim($context)->assertOk();

        // The pool is what nobody holds, and it does not carry the row the first
        // employee took; the second employee's own list is empty.
        $this->authenticate($second);

        $pool = $this->getJson('/api/v1/providers/'.$context['provider'].'/appointments?confirmation_state=booked&confirmation_owner=none');
        $pool->assertOk();
        $this->assertSame(0, count((array) $pool->json('data')));

        $mine = $this->getJson('/api/v1/providers/'.$context['provider'].'/appointments?confirmation_owner=me');
        $mine->assertOk();
        $this->assertSame(0, count((array) $mine->json('data')));

        // And the owner sees it as theirs.
        $this->authenticate($first);
        $owned = $this->getJson('/api/v1/providers/'.$context['provider'].'/appointments?confirmation_owner=me');
        $owned->assertOk();
        $owned->assertJsonPath('data.0.confirmation_claimed_by_me', true);
    }

    public function test_one_employees_load_is_the_managers_filter_and_never_the_phone_lines(): void
    {
        $context = $this->context();
        $first = $this->makeCallCenterEmployee($context);
        $second = $this->makeCallCenterEmployee($context);

        $this->authenticate($first);
        $this->claim($context)->assertOk();

        // The three filters the phone line is given are the pool, everything it may see,
        // and its own. Naming a colleague is not a fourth one: the answer is a refusal,
        // not a list that quietly means something else.
        $this->authenticate($second);

        $this->getJson('/api/v1/providers/'.$context['provider'].'/appointments?confirmation_owner='.$first)
            ->assertForbidden()
            ->assertJsonPath('reason', 'claim_filter_forbidden');

        // The manager reads every load, so the name is his to sort by.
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

        $this->getJson('/api/v1/providers/'.$context['provider'].'/appointments?confirmation_owner='.$first)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.confirmation_claimed_by_me', false);
    }

    public function test_cancelling_releases_the_call(): void
    {
        $context = $this->context();
        $this->actingAsCallCenter($context);

        $this->postJson('/api/v1/appointments/'.$context['appointment'].'/cancel', ['reason' => 'patient cancelled on the phone'])
            ->assertOk();

        $row = (array) DB::table('appointments')->where('id', $context['appointment'])->first(['confirmation_state', 'confirmation_owner_user_id']);
        $this->assertSame('cancelled', (string) $row['confirmation_state']);
        $this->assertNull($row['confirmation_owner_user_id']);
    }

    public function test_the_same_employee_cannot_record_the_call_twice(): void
    {
        $context = $this->context();
        $this->actingAsCallCenter($context);

        $this->postJson('/api/v1/providers/'.$context['provider'].'/appointments/'.$context['appointment'].'/confirm-booking')
            ->assertOk();

        // A double press on the same button is the same call: the second one is refused
        // rather than writing the decision again.
        $this->postJson('/api/v1/providers/'.$context['provider'].'/appointments/'.$context['appointment'].'/confirm-booking')
            ->assertStatus(409);

        $this->assertSame(
            1,
            DB::table('provider_audit_log')->where('action', 'appointment.confirmation.confirmed')->count(),
        );
    }

    public function test_the_revision_token_moves_only_when_the_day_moves(): void
    {
        $context = $this->context();
        $employee = $this->makeCallCenterEmployee($context);
        $this->authenticate($employee);

        $before = $this->getJson('/api/v1/providers/'.$context['provider'].'/appointments/revision')
            ->assertOk()
            ->json('revision');

        // Nothing happened, so the token the screen holds still describes the day.
        $again = $this->getJson('/api/v1/providers/'.$context['provider'].'/appointments/revision')->json('revision');
        $this->assertSame($before, $again);

        $this->claim($context)->assertOk();

        $after = $this->getJson('/api/v1/providers/'.$context['provider'].'/appointments/revision')->json('revision');
        $this->assertNotSame($before, $after);
    }

    public function test_the_revision_token_counts_only_the_rows_this_employee_may_read(): void
    {
        $context = $this->context();
        $first = $this->makeCallCenterEmployee($context);
        $second = $this->makeCallCenterEmployee($context);

        $this->authenticate($second);
        $this->assertSame(1, $this->getJson('/api/v1/providers/'.$context['provider'].'/appointments/revision')->json('rows'));

        // The first employee takes the call: the second one's day holds nothing now, and
        // his poll is told so - the row leaves the list without the browser hiding it.
        $this->authenticate($first);
        $this->claim($context)->assertOk();

        $this->authenticate($second);
        $this->assertSame(0, $this->getJson('/api/v1/providers/'.$context['provider'].'/appointments/revision')->json('rows'));
    }

    public function test_a_confirmed_call_keeps_its_state_and_its_owner_on_the_day_it_happens(): void
    {
        $context = $this->context();
        $employee = $this->makeCallCenterEmployee($context);
        $this->authenticate($employee);
        $this->claim($context)->assertOk();
        $this->postJson('/api/v1/providers/'.$context['provider'].'/appointments/'.$context['appointment'].'/confirm-booking')
            ->assertOk();

        // Nothing about a new day touches the call: the decision and the employee who
        // made it are on the row, and only a cancellation clears them.
        $row = (array) DB::table('appointments')->where('id', $context['appointment'])->first(['confirmation_state', 'confirmation_owner_user_id']);
        $this->assertSame('confirmed', (string) $row['confirmation_state']);
        $this->assertSame($employee, (string) $row['confirmation_owner_user_id']);

        // And the day's own list still carries it, asked the way the screen asks: one
        // day either side, because the API compares the UTC column.
        $list = $this->getJson('/api/v1/providers/'.$context['provider'].'/appointments?from=2027-12-06&to=2027-12-08');
        $list->assertOk();
        $list->assertJsonPath('data.0.confirmation_state', 'confirmed');
        $list->assertJsonPath('data.0.branch_timezone', 'Africa/Cairo');
    }

    public function test_a_booking_after_midnight_is_on_the_day_the_branch_opens(): void
    {
        $context = $this->context();

        // Half past midnight on the eighth in Cairo is half past ten on the seventh in
        // UTC. The screen places it on the eighth because the row carries the branch's
        // timezone, and the window it asks for is wide enough to contain it.
        $slot = $this->makeSlot($context['provider'], $context['branch'], $context['offering'], 1, '2027-12-07 22:30:00');
        $appointment = $this->makeAppointment($context['provider'], $context['branch'], $context['offering'], $context['doctor'], $context['patient'], $slot, '2027-12-07 22:30:00');
        $this->makeReservation($context['provider'], $appointment, $slot, $context['patient'], 'confirmed');
        DB::table('appointment_slots')->where('id', $slot)->update(['status' => 'held']);

        $employee = $this->makeCallCenterEmployee($context);
        $this->authenticate($employee);

        $list = $this->getJson('/api/v1/providers/'.$context['provider'].'/appointments?from=2027-12-07&to=2027-12-09');
        $list->assertOk();

        $row = collect((array) $list->json('data'))->firstWhere('id', $appointment);
        $this->assertNotNull($row, 'the visit is not in the window the screen asks for');
        // Stored to the microsecond: the moment is what matters, not the trailing zeros.
        $this->assertStringStartsWith('2027-12-07 22:30:00', (string) $row['starts_at']);
        $this->assertSame('Africa/Cairo', (string) $row['branch_timezone']);
    }

    public function test_two_employees_cannot_both_take_the_same_call(): void
    {
        $context = $this->context();
        $first = $this->makeCallCenterEmployee($context);
        $second = $this->makeCallCenterEmployee($context);
        $base = '/api/v1/providers/'.$context['provider'].'/appointments/'.$context['appointment'];

        $this->authenticate($first);
        $this->postJson($base.'/claim')->assertOk();

        $this->authenticate($second);
        $refused = $this->postJson($base.'/claim')->assertStatus(409);

        // The refusal says what to do about it, not just that it happened.
        $refused->assertJsonPath('reason', 'claim_taken');
        $this->assertNotSame('', (string) $refused->json('message'));

        $this->assertSame($first, (string) DB::table('appointments')->where('id', $context['appointment'])->value('confirmation_owner_user_id'));
    }

    public function test_a_holder_gives_the_call_back_and_it_returns_to_the_pool(): void
    {
        $context = $this->context();
        $employee = $this->makeCallCenterEmployee($context);
        $base = '/api/v1/providers/'.$context['provider'].'/appointments/'.$context['appointment'];

        $this->authenticate($employee);
        $this->postJson($base.'/claim')->assertOk();

        $this->deleteJson($base.'/claim')->assertOk()->assertJsonPath('released', true);

        $this->assertNull(DB::table('appointments')->where('id', $context['appointment'])->value('confirmation_owner_user_id'));
        $this->assertSame(
            1,
            DB::table('provider_audit_log')->where('entity_id', $context['appointment'])->where('action', 'appointment.confirmation.released')->count(),
        );

        $next = $this->makeCallCenterEmployee($context);
        $this->authenticate($next);
        $this->postJson($base.'/claim')->assertOk();
        $this->assertSame($next, (string) DB::table('appointments')->where('id', $context['appointment'])->value('confirmation_owner_user_id'));
    }

    public function test_a_manager_takes_a_call_over_and_the_record_says_it_changed_hands(): void
    {
        $context = $this->context();
        $employee = $this->makeCallCenterEmployee($context);
        $base = '/api/v1/providers/'.$context['provider'].'/appointments/'.$context['appointment'];

        $this->authenticate($employee);
        $this->postJson($base.'/claim')->assertOk();

        $manager = $this->makeUser();
        $membership = $this->makeMembership($context['provider'], $manager);
        $this->makeCapabilityGrant($context['provider'], $membership, 'staff');
        $this->authenticate($manager);

        $this->postJson($base.'/claim/takeover')
            ->assertOk()
            ->assertJsonPath('confirmation_owner_user_id', $manager)
            ->assertJsonPath('previous_owner_user_id', $employee);

        $this->assertSame(
            1,
            DB::table('provider_audit_log')->where('entity_id', $context['appointment'])->where('action', 'appointment.confirmation.taken_over')->count(),
        );
    }

    public function test_a_colleagues_call_is_refused_in_a_sentence_that_names_the_holder(): void
    {
        $context = $this->context();
        $holder = $this->makeCallCenterEmployee($context);
        $other = $this->makeCallCenterEmployee($context);
        $base = '/api/v1/providers/'.$context['provider'].'/appointments/'.$context['appointment'];

        $this->authenticate($holder);
        $this->postJson($base.'/claim')->assertOk();

        $this->authenticate($other);
        $refused = $this->postJson($base.'/confirm-booking');

        $refused->assertStatus(409);
        $refused->assertJsonPath('reason', 'claimed_by_colleague');
        $this->assertNotSame('', (string) $refused->json('message'));
        $this->assertSame('booked', (string) DB::table('appointments')->where('id', $context['appointment'])->value('confirmation_state'));
        $this->assertSame($holder, (string) DB::table('appointments')->where('id', $context['appointment'])->value('confirmation_owner_user_id'));
    }

    public function test_a_staff_reschedule_needs_no_verified_phone(): void
    {
        $context = $this->context();
        $employee = $this->makeCallCenterEmployee($context);

        // The call centre moves visits all day and its accounts carry a grant, not a
        // patient's number: the proof belongs to the patient's own registration.
        DB::table('users')->where('id', $employee)->update(['phone_verified_at' => null]);
        $this->authenticate($employee);

        $target = $this->makeSlot($context['provider'], $context['branch'], $context['offering'], 1, '2027-12-07 11:00:00');

        $moved = $this->postJson('/api/v1/providers/'.$context['provider'].'/appointments/'.$context['appointment'].'/reschedule', ['slot_id' => $target]);

        // The move writes a new visit, so the answer is the 201 a new booking gets.
        $moved->assertCreated();
        $moved->assertJsonPath('status', 'rescheduled');

        $newId = (string) $moved->json('appointment_id');
        // The same visit at its new time: the id the patient holds does not change.
        $this->assertSame($context['appointment'], $newId);
        // The operator moved it on the patient's word, so the new time is مؤكد from
        // the moment it lands: no second call is needed to say so.
        $this->assertSame('confirmed', (string) DB::table('appointments')->where('id', $newId)->value('confirmation_state'));
    }

    public function test_a_move_reaches_the_desk_even_when_the_patient_has_no_account(): void
    {
        $context = $this->context();
        // The patient the desk typed in has no login at all, so the only way to tell them
        // the visit moved is a person from the centre picking up the telephone.
        DB::table('patients')->where('id', $context['patient'])->update(['user_id' => null]);

        // The centre's manager is the desk here: the recipient the event is meant to reach.
        $this->makeSupervisor($context);
        $this->actingAsCallCenter($context);
        $target = $this->makeSlot($context['provider'], $context['branch'], $context['offering'], 1, '2027-12-07 12:00:00');

        $this->postJson('/api/v1/providers/'.$context['provider'].'/appointments/'.$context['appointment'].'/reschedule', ['slot_id' => $target])
            ->assertCreated();

        $event = DB::table('outbox_events')->where('event_type', 'appointment.rescheduled')->latest('occurred_at')->first();

        $this->assertNotNull($event, 'a move must write an event');
        $this->assertNotSame([], (array) json_decode((string) $event->recipients, true), 'the desk has to be told');
    }

    public function test_the_desk_moving_the_operators_own_visit_is_still_the_desk(): void
    {
        $context = $this->context();
        $employee = $this->makeCallCenterEmployee($context);

        // The visit is on the operator's own name, and they are moving it from the
        // desk's door: the desk is acting, not the patient.
        DB::table('patients')->where('id', $context['patient'])->update(['user_id' => $employee]);
        $this->authenticate($employee);

        $target = $this->makeSlot($context['provider'], $context['branch'], $context['offering'], 1, '2027-12-12 09:00:00');

        $moved = $this->postJson('/api/v1/providers/'.$context['provider'].'/appointments/'.$context['appointment'].'/reschedule', ['slot_id' => $target]);

        $moved->assertCreated();

        $newId = (string) $moved->json('appointment_id');
        $this->assertSame('confirmed', (string) DB::table('appointments')->where('id', $newId)->value('confirmation_state'));
    }

    public function test_the_same_person_on_the_patient_route_is_the_patient_moving_it(): void
    {
        $context = $this->context();
        $employee = $this->makeCallCenterEmployee($context);

        // Same person, same visit, the other door: the route decides, so the move is
        // the patient's own and nobody has rung about the new time.
        DB::table('patients')->where('id', $context['patient'])->update(['user_id' => $employee]);
        $this->authenticate($employee);

        $target = $this->makeSlot($context['provider'], $context['branch'], $context['offering'], 1, '2027-12-13 09:00:00');

        // The patient asks and the centre agrees; the visit that moves is the same visit,
        // and nobody has rung about the new time, so it is still محجوز.
        $asked = $this->postJson('/api/v1/appointments/'.$context['appointment'].'/reschedule', ['slot_id' => $target]);

        $asked->assertStatus(202);

        app(RescheduleRequests::class)->approve($context['provider'], (string) $asked->json('request.id'), $this->makeUser());

        $newId = $context['appointment'];
        $this->assertSame('booked', (string) DB::table('appointments')->where('id', $newId)->value('confirmation_state'));
    }

    public function test_a_patient_move_leaves_the_new_visit_booked(): void
    {
        $context = $this->context();

        // Nobody rang this patient about the new time: a move the patient makes
        // themselves is a booking until the centre says otherwise.
        $target = $this->makeSlot($context['provider'], $context['branch'], $context['offering'], 1, '2027-12-07 11:30:00');

        $moved = app(BookingService::class)->reschedule(
            $context['provider'],
            $context['appointment'],
            $target,
            $this->makeUser(),
            AppointmentHistory::PATIENT,
        );

        $this->assertTrue($moved->isSuccess(), 'reschedule refused: '.$moved->reason);
        $this->assertSame('booked', (string) DB::table('appointments')->where('id', $moved->appointmentId)->value('confirmation_state'));
        $this->assertNull(DB::table('appointments')->where('id', $moved->appointmentId)->value('confirmation_owner_user_id'));
        // The visit's own lifecycle is carried across the move: it is still a live
        // booking, not a cancelled one, and it can be moved again.
        $this->assertSame('confirmed', (string) DB::table('appointments')->where('id', $moved->appointmentId)->value('status'));
    }

    public function test_the_centre_takes_a_booking_without_a_verified_phone(): void
    {
        $context = $this->context();
        $employee = $this->makeCallCenterEmployee($context);
        DB::table('users')->where('id', $employee)->update(['phone_verified_at' => null]);
        $this->authenticate($employee);

        $target = $this->makeSlot($context['provider'], $context['branch'], $context['offering'], 1, '2027-12-10 09:00:00');

        $booked = $this->withHeaders(['Idempotency-Key' => 'the-desk-took-it'])
            ->postJson('/api/v1/providers/'.$context['provider'].'/appointments', [
                'slot_id' => $target,
                'patient_id' => $context['patient'],
            ]);

        $booked->assertCreated();
        $booked->assertJsonPath('status', 'confirmed');

        $id = (string) $booked->json('appointment_id');
        // Taken by the centre, with the patient on the phone: مؤكد as it is taken.
        $this->assertSame('confirmed', (string) DB::table('appointments')->where('id', $id)->value('confirmation_state'));
        $this->assertSame(
            1,
            DB::table('provider_audit_log')->where('entity_id', $id)->where('action', 'appointment.confirmation.confirmed')->count(),
        );
    }

    public function test_the_desk_cannot_take_a_booking(): void
    {
        $context = $this->context();

        $desk = $this->makeUser();
        $membership = $this->makeMembership($context['provider'], $desk);
        $this->makeCapabilityGrant($context['provider'], $membership, 'operations');
        $this->authenticate($desk);

        $target = $this->makeSlot($context['provider'], $context['branch'], $context['offering'], 1, '2027-12-11 09:00:00');

        $this->withHeaders(['Idempotency-Key' => 'the-desk-tried'])
            ->postJson('/api/v1/providers/'.$context['provider'].'/appointments', [
                'slot_id' => $target,
                'patient_id' => $context['patient'],
            ])
            ->assertForbidden();
    }

    public function test_a_booking_the_centre_takes_is_confirmed_as_it_is_taken(): void
    {
        $context = $this->context();

        $target = $this->makeSlot($context['provider'], $context['branch'], $context['offering'], 1, '2027-12-08 09:00:00');

        $booked = app(BookingService::class)->book(
            $context['provider'],
            $target,
            $context['patient'],
            $this->makeUser(),
            'staff-took-it',
            'call_center',
            AppointmentHistory::PROVIDER,
        );

        $this->assertTrue($booked->isSuccess(), 'booking refused: '.$booked->reason);
        $this->assertSame('confirmed', (string) DB::table('appointments')->where('id', $booked->appointmentId)->value('confirmation_state'));
    }

    public function test_a_booking_the_desk_takes_is_confirmed_and_cannot_be_phone_confirmed(): void
    {
        $context = $this->context();

        // The desk: reception books in person, and holds the booking grant that lets it.
        $desk = $this->makeUser();
        $membership = $this->makeMembership($context['provider'], $desk);
        DB::table('provider_memberships')->where('id', $membership)->update(['post' => 'reception']);
        $this->makeCapabilityGrant($context['provider'], $membership, 'booking');
        $this->makeCapabilityGrant($context['provider'], $membership, 'operations');

        $target = $this->makeSlot($context['provider'], $context['branch'], $context['offering'], 1, '2027-12-14 09:00:00');

        $this->authenticate($desk);
        $booked = $this->withHeaders(['Idempotency-Key' => 'the-desk-booked-it'])
            ->postJson('/api/v1/providers/'.$context['provider'].'/appointments', [
                'slot_id' => $target,
                'patient_id' => $context['patient'],
            ]);

        $booked->assertCreated();
        $id = (string) $booked->json('appointment_id');

        // The row says who took it, and a booking taken at the desk is settled as it is
        // taken: the patient is standing at the counter, so there is nothing left to ring
        // them about. Only a booking the patient makes alone still owes its call.
        $this->assertSame('reception', (string) DB::table('appointments')->where('id', $id)->value('booking_channel'));
        $this->assertSame('confirmed', (string) DB::table('appointments')->where('id', $id)->value('confirmation_state'));
        $this->assertSame(
            (string) DB::table('users')->where('id', $desk)->value('id'),
            (string) DB::table('appointments')->where('id', $id)->value('confirmation_owner_user_id'),
        );

        // The call centre still may not record a phone call on it: there was no call.
        $employee = $this->makeCallCenterEmployee($context);
        $this->authenticate($employee);
        $base = '/api/v1/providers/'.$context['provider'].'/appointments/'.$id;

        // A settled visit is not a call to claim either: there is nothing to decide.
        $this->postJson($base.'/claim')
            ->assertStatus(409)
            ->assertJsonPath('reason', 'confirmation_already_decided');
        $this->postJson($base.'/confirm-booking')
            ->assertStatus(409)
            ->assertJsonPath('reason', 'phone_confirmation_needs_a_phone_booking');

        $this->assertSame('confirmed', (string) DB::table('appointments')->where('id', $id)->value('confirmation_state'));
    }

    public function test_a_desk_visit_that_is_moved_stays_confirmed(): void
    {
        $context = $this->context();

        $target = $this->makeSlot($context['provider'], $context['branch'], $context['offering'], 1, '2027-12-15 09:00:00');
        $later = $this->makeSlot($context['provider'], $context['branch'], $context['offering'], 1, '2027-12-16 09:00:00');

        $booked = app(BookingService::class)->book(
            $context['provider'],
            $target,
            $context['patient'],
            $this->makeUser(),
            'the-desk-booked-and-moved',
            'reception',
            AppointmentHistory::PROVIDER,
        );

        $this->assertTrue($booked->isSuccess(), 'booking refused: '.$booked->reason);
        $this->assertSame('confirmed', (string) DB::table('appointments')->where('id', $booked->appointmentId)->value('confirmation_state'));

        // The desk moves it on the patient's word. The move is not a call, but the visit
        // was already settled: sending it back to محجوز would put a booking nobody may
        // phone-confirm into the call worklist.
        $moved = app(BookingService::class)->reschedule(
            $context['provider'],
            (string) $booked->appointmentId,
            $later,
            $this->makeUser(),
            AppointmentHistory::PROVIDER,
            null,
            false,
        );

        $this->assertTrue($moved->isSuccess(), 'move refused: '.$moved->reason);
        $this->assertSame('confirmed', (string) DB::table('appointments')->where('id', $booked->appointmentId)->value('confirmation_state'));
    }

    public function test_a_booking_the_patient_makes_alone_is_only_booked(): void
    {
        $context = $this->context();

        $target = $this->makeSlot($context['provider'], $context['branch'], $context['offering'], 1, '2027-12-09 09:00:00');

        $booked = app(BookingService::class)->book(
            $context['provider'],
            $target,
            $context['patient'],
            $this->makeUser(),
            'patient-booked-it',
            'api',
            AppointmentHistory::PATIENT,
        );

        $this->assertTrue($booked->isSuccess(), 'booking refused: '.$booked->reason);
        $this->assertSame('booked', (string) DB::table('appointments')->where('id', $booked->appointmentId)->value('confirmation_state'));
    }

    public function test_a_staff_cancel_needs_no_verified_phone(): void
    {
        $context = $this->context();
        $employee = $this->makeCallCenterEmployee($context);

        // The number's proof belongs to the patient's own registration. A member the
        // centre invited has an account and a grant, and may let a slot go without one.
        DB::table('users')->where('id', $employee)->update(['phone_verified_at' => null]);
        $this->authenticate($employee);

        $this->postJson('/api/v1/appointments/'.$context['appointment'].'/cancel', ['reason' => 'patient cancelled on the phone'])
            ->assertOk();

        $this->assertSame(
            'cancelled',
            (string) DB::table('appointments')->where('id', $context['appointment'])->value('confirmation_state'),
        );
    }

    public function test_a_supervisor_can_cancel_from_the_centre(): void
    {
        $context = $this->context();
        $supervisor = $this->makeUser();
        $membership = $this->makeMembership($context['provider'], $supervisor);

        DB::table('provider_role_assignments')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $context['provider'],
            'membership_id' => $membership,
            'role' => 'provider_supervisor',
            'branch_id' => null,
            'status' => 'active',
            'starts_at' => now(),
            'ends_at' => null,
        ]);

        $this->authenticate($supervisor);

        $this->postJson('/api/v1/appointments/'.$context['appointment'].'/cancel', ['reason' => 'the centre is closing early'])
            ->assertOk();
    }

    public function test_once_the_call_confirms_only_the_manager_may_cancel_the_visit(): void
    {
        $context = $this->context();
        // The call is the employee's own: claiming it first is what the screen does, and a
        // call somebody else holds is the case the manager's role is meant to clear.
        $this->actingAsCallCenter($context);

        $this->postJson('/api/v1/providers/'.$context['provider'].'/appointments/'.$context['appointment'].'/confirm-booking')
            ->assertOk();

        // The phone line decided what the call said; ending the visit afterwards is the
        // manager's decision, and the refusal names it rather than hiding behind a 404.
        $this->postJson('/api/v1/appointments/'.$context['appointment'].'/cancel', ['reason' => 'the patient called back'])
            ->assertForbidden()
            ->assertJsonPath('reason', 'manager_only');

        $this->assertSame('confirmed', (string) DB::table('appointments')->where('id', $context['appointment'])->value('confirmation_state'));
        $this->assertSame(0, DB::table('appointment_status_history')->where('appointment_id', $context['appointment'])->where('to_status', 'like', 'cancelled_by_%')->count());
    }

    public function test_the_manager_cancels_a_visit_the_call_centre_confirmed(): void
    {
        $context = $this->context();
        $this->actingAsCallCenter($context);

        $this->postJson('/api/v1/providers/'.$context['provider'].'/appointments/'.$context['appointment'].'/confirm-booking')
            ->assertOk();

        // The manager is above the claim: the call centre's employee still holds this one.
        $this->authenticate($this->makeSupervisor($context));

        $this->postJson('/api/v1/appointments/'.$context['appointment'].'/cancel', ['reason' => 'طلب المريض'])
            ->assertOk()
            ->assertJsonPath('status', 'cancelled_by_provider');

        $row = (array) DB::table('appointments')->where('id', $context['appointment'])->first(['confirmation_state', 'status', 'booking_reference']);

        // The same cancel as everywhere: the call is off, the visit is cancelled, and the
        // reference stays on the row rather than dying with it.
        $this->assertSame('cancelled', (string) $row['confirmation_state']);
        $this->assertSame('cancelled_by_provider', (string) $row['status']);
        $this->assertNotSame('', (string) $row['booking_reference']);

        // The slot goes back to the doctor's week.
        $this->assertSame('open', (string) DB::table('appointment_slots')->where('id', $context['slot'])->value('status'));

        // One history row, with the actor and the reason on it.
        $history = (array) DB::table('appointment_status_history')
            ->where('appointment_id', $context['appointment'])
            ->where('to_status', 'cancelled_by_provider')
            ->first(['actor_user_id', 'reason']);

        $this->assertNotNull($history);
        $this->assertSame('طلب المريض', (string) $history['reason']);
    }

    public function test_the_desk_cannot_cancel_a_visit(): void
    {
        $context = $this->context();
        $desk = $this->makeUser();
        $membership = $this->makeMembership($context['provider'], $desk);
        $this->makeCapabilityGrant($context['provider'], $membership, 'operations');

        $this->authenticate($desk);

        // Ending a visit belongs to the phone line, and to the supervisor above it: the
        // desk's own grant does not carry it, and no verified number makes it carry it.
        $this->postJson('/api/v1/appointments/'.$context['appointment'].'/cancel', ['reason' => 'desk changed its mind'])
            ->assertStatus(403);
    }

    public function test_the_default_list_hides_a_colleagues_claimed_call(): void
    {
        $context = $this->context();
        $first = $this->makeCallCenterEmployee($context);
        $second = $this->makeCallCenterEmployee($context);

        $this->authenticate($first);
        $this->claim($context)->assertOk();

        // The second employee asks for the day with no filter at all: the row the first
        // one took is not in the answer, rather than in it and hidden by the screen.
        $this->authenticate($second);
        $plain = $this->getJson('/api/v1/providers/'.$context['provider'].'/appointments');
        $plain->assertOk();
        $this->assertSame(0, count((array) $plain->json('data')));

        // The employee who took the call still reads it, and reads it as theirs.
        $this->authenticate($first);
        $owned = $this->getJson('/api/v1/providers/'.$context['provider'].'/appointments');
        $owned->assertOk();
        $owned->assertJsonPath('data.0.confirmation_claimed_by_me', true);
    }

    public function test_the_desk_still_reads_a_call_another_employee_took(): void
    {
        $context = $this->context();
        $first = $this->makeCallCenterEmployee($context);

        $this->authenticate($first);
        $this->claim($context)->assertOk();

        // The desk has to know who is calling whom, so its list keeps the whole day.
        $desk = $this->makeUser();
        $membership = $this->makeMembership($context['provider'], $desk);
        $this->makeCapabilityGrant($context['provider'], $membership, 'operations');
        $this->authenticate($desk);

        $this->getJson('/api/v1/providers/'.$context['provider'].'/appointments')
            ->assertOk()
            ->assertJsonPath('data.0.confirmation_claimed_by_me', false)
            ->assertJsonPath('data.0.confirmation_state', 'booked');
    }

    public function test_the_owner_runs_the_call_without_a_single_capability(): void
    {
        $context = $this->context();
        $base = '/api/v1/providers/'.$context['provider'].'/appointments/'.$context['appointment'];

        // Nothing is granted in this provider: the owner's role is all he has, and it has
        // to be enough. He is the only person who administers his centre and he cannot
        // grant himself anything, so a missing capability must not lock him out of his own
        // operations with no way back that does not involve someone else.
        $this->assertSame(0, DB::table('provider_capability_assignments')
            ->where('provider_id', $context['provider'])
            ->where('status', 'active')
            ->count());

        $owner = $this->makeSupervisor($context);
        $this->authenticate($owner);

        // Claim, give it back, claim again.
        $this->postJson($base.'/claim')->assertOk();
        $this->assertSame($owner, (string) DB::table('appointments')->where('id', $context['appointment'])->value('confirmation_owner_user_id'));

        $this->deleteJson($base.'/claim')->assertOk()->assertJsonPath('released', true);
        $this->assertNull(DB::table('appointments')->where('id', $context['appointment'])->value('confirmation_owner_user_id'));

        // A call the desk took is his to take over, with no staff grant of his own.
        $employee = $this->makeCallCenterEmployee($context);
        $this->authenticate($employee);
        $this->postJson($base.'/claim')->assertOk();

        $this->authenticate($owner);
        $this->postJson($base.'/claim/takeover')
            ->assertOk()
            ->assertJsonPath('confirmation_owner_user_id', $owner);

        // And he records the patient's answer himself.
        $this->postJson($base.'/confirm-booking')->assertOk();
        $this->assertSame('confirmed', (string) DB::table('appointments')->where('id', $context['appointment'])->value('confirmation_state'));
    }

    public function test_the_desk_books_and_collects_but_takes_no_call(): void
    {
        $context = $this->context();
        $base = '/api/v1/providers/'.$context['provider'].'/appointments/'.$context['appointment'];

        // The desk holds everything the phone line has except the calls themselves, so a
        // grant is what keeps the two apart rather than the absence of operations.
        $desk = $this->makeUser();
        $membership = $this->makeMembership($context['provider'], $desk);

        foreach (['booking', 'operations', 'collection'] as $capability) {
            $this->makeCapabilityGrant($context['provider'], $membership, $capability);
        }

        $this->authenticate($desk);

        $this->postJson($base.'/claim')->assertForbidden()->assertJsonPath('reason', 'calls_capability_required');
        $this->postJson($base.'/confirm-booking')->assertForbidden()->assertJsonPath('reason', 'calls_capability_required');

        $this->assertNull(DB::table('appointments')->where('id', $context['appointment'])->value('confirmation_owner_user_id'));
        $this->assertSame('booked', (string) DB::table('appointments')->where('id', $context['appointment'])->value('confirmation_state'));
    }

    public function test_a_branch_supervisor_without_the_calls_grant_is_still_refused(): void
    {
        $context = $this->context();
        $base = '/api/v1/providers/'.$context['provider'].'/appointments/'.$context['appointment'];

        // People management and no booking: the owner exception is the role, not the
        // `staff` capability, so this member is held to the grant like anyone else.
        $delegate = $this->makeUser();
        $membership = $this->makeMembership($context['provider'], $delegate);
        $this->makeCapabilityGrant($context['provider'], $membership, 'staff');

        $this->authenticate($delegate);

        $this->postJson($base.'/claim')->assertForbidden()->assertJsonPath('reason', 'calls_capability_required');
        $this->postJson($base.'/confirm-booking')->assertForbidden()->assertJsonPath('reason', 'calls_capability_required');

        $this->assertNull(DB::table('appointments')->where('id', $context['appointment'])->value('confirmation_owner_user_id'));
        $this->assertSame('booked', (string) DB::table('appointments')->where('id', $context['appointment'])->value('confirmation_state'));
    }

    /**
     * @param  array<string, string>  $context
     */
    private function makeCallCenterEmployee(array $context): string
    {
        $user = $this->makeUser();
        $membership = $this->makeMembership($context['provider'], $user);
        // The post is what the visit records as its channel: the phone line's own post is
        // call_center, and that is the one fact the phone confirmation reads.
        DB::table('provider_memberships')->where('id', $membership)->update(['post' => 'call_center']);
        $this->makeCapabilityGrant($context['provider'], $membership, 'booking');
        $this->makeCapabilityGrant($context['provider'], $membership, 'calls');

        return $user;
    }

    /**
     * The centre's owner: the role and no grants at all.
     *
     * @param  array<string, string>  $context
     */
    private function makeSupervisor(array $context): string
    {
        $user = $this->makeUser();
        $membership = $this->makeMembership($context['provider'], $user);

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

        return $user;
    }

    /**
     * @return array<string, string>
     */
    private function context(): array
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $service = $this->makeService($provider);
        $doctor = $this->makeDoctorProfile();
        $offering = $this->makeOffering($provider, $branch, $doctor, $service);
        $slot = $this->makeSlot($provider, $branch, $offering, 1, '2027-12-07 09:00:00');
        $patient = $this->makePatient();

        $appointment = $this->makeAppointment($provider, $branch, $offering, $doctor, $patient, $slot, '2027-12-07 09:00:00');
        $this->makeReservation($provider, $appointment, $slot, $patient, 'confirmed');

        // A booked slot is closed: the fixture writes the reservation, this writes the
        // slot's own status, which is what the booking path does in the same transaction.
        DB::table('appointment_slots')->where('id', $slot)->update(['status' => 'held']);

        return [
            'provider' => $provider,
            'branch' => $branch,
            'doctor' => $doctor,
            'offering' => $offering,
            'slot' => $slot,
            'patient' => $patient,
            'appointment' => $appointment,
        ];
    }

    /**
     * @param  array<string, string>  $context
     */
    private function actingAsCallCenter(array $context): void
    {
        $user = $this->makeCallCenterEmployee($context);
        $this->authenticate($user);
        $this->claim($context)->assertOk();
    }

    private function claim(array $context): TestResponse
    {
        return $this->postJson('/api/v1/providers/'.$context['provider'].'/appointments/'.$context['appointment'].'/claim');
    }

    private function authenticate(string $userId): void
    {
        // Two identities in one test: the resolved guard is cached on the application, so
        // it has to be forgotten before the next request or the second employee would be
        // answered as the first one.
        $this->app['auth']->forgetGuards();

        $user = User::query()->findOrFail($userId);
        $this->withToken((string) $user->createToken('confirmation-call-test')->plainTextToken);
    }
}
