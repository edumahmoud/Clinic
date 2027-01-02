<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * The day a doctor asks a patient to come back, and the queue that turns it into a visit.
 *
 * The doctor decides the day inside his own visit and needs no booking grant; the centre
 * rings the patient, records that it did, and names the appointment the request became.
 * Nothing here holds a slot or a price, so a follow-up nobody booked stays visible.
 */
final class FollowUpApiTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    /**
     * @return array{provider: string, branch: string, doctor: string, doctor_user: string, patient: string, patient_user: string, appointment: string}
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

        $patientUser = $this->makeRegisteredPatient('+201000000921');
        $patient = $this->makePatient($patientUser);
        DB::table('patients')->where('id', $patient)->update([
            'display_name' => 'منى عبد الرحمن',
            'phone' => '+201000000921',
        ]);

        return [
            'provider' => $provider,
            'branch' => $branch,
            'doctor' => $doctor,
            'doctor_user' => $doctorUser,
            'patient' => $patient,
            'patient_user' => $patientUser,
            'appointment' => $this->makeAppointment($provider, $branch, $offering, $doctor, $patient, null),
        ];
    }

    public function test_the_visit_doctor_sets_the_day_and_the_centre_sees_it_in_its_queue(): void
    {
        $context = $this->context();
        $day = now()->addDays(14)->format('Y-m-d');

        $this->authenticate($context['doctor_user']);

        $this->postJson($this->writePath($context), ['due_on' => $day, 'note' => 'مراجعة الحشو'])
            ->assertCreated()
            ->assertJsonPath('state', 'pending')
            ->assertJsonPath('due_on', $day)
            ->assertJsonPath('appointment_id', $context['appointment']);

        $this->authenticate($this->supervisorFor($context['provider']));

        $queue = $this->getJson('/api/v1/providers/'.$context['provider'].'/follow-ups')->assertOk();
        $queue->assertJsonCount(1, 'data');
        $queue->assertJsonPath('data.0.patient_name', 'منى عبد الرحمن');
        $queue->assertJsonPath('data.0.patient_phone', '+201000000921');
        $queue->assertJsonPath('data.0.due_on', $day);
        $queue->assertJsonPath('data.0.appointment_id', $context['appointment']);
        $queue->assertJsonPath('data.0.state', 'pending');
    }

    public function test_the_visit_reads_the_day_it_asked_for_and_a_visit_without_one_reads_null(): void
    {
        $context = $this->context();
        $this->authenticate($context['doctor_user']);

        $path = '/api/v1/providers/'.$context['provider'].'/appointments/'.$context['appointment'].'/follow-up';

        // No follow-up yet: the visit says so plainly instead of an empty object.
        $this->getJson($path)->assertOk()->assertJsonPath('data', null);

        $day = now()->addDays(10)->format('Y-m-d');
        $this->postJson($this->writePath($context), ['due_on' => $day])->assertCreated();

        $this->getJson($path)->assertOk()->assertJsonPath('data.due_on', $day)->assertJsonPath('data.state', 'pending');
    }

    public function test_another_doctor_cannot_read_the_visits_follow_up(): void
    {
        $context = $this->context();
        $otherDoctor = $this->makeUser();
        $this->makeDoctorProfile($otherDoctor);
        $this->makeMembership($context['provider'], $otherDoctor);

        $this->authenticate($otherDoctor);

        $this->getJson('/api/v1/providers/'.$context['provider'].'/appointments/'.$context['appointment'].'/follow-up')
            ->assertForbidden()
            ->assertJsonPath('reason', 'clinical_access_refused');
    }

    public function test_only_the_visit_doctor_sets_the_day(): void
    {
        $context = $this->context();
        $otherDoctor = $this->makeUser();
        $this->makeDoctorProfile($otherDoctor);
        $this->makeMembership($context['provider'], $otherDoctor);

        $this->authenticate($otherDoctor);

        $this->postJson($this->writePath($context), ['due_on' => now()->addDays(7)->format('Y-m-d')])
            ->assertForbidden()
            ->assertJsonPath('reason', 'not_the_appointment_doctor');
    }

    public function test_a_visit_that_is_over_takes_no_follow_up(): void
    {
        $context = $this->context();
        DB::table('appointments')->where('id', $context['appointment'])->update(['status' => 'completed']);

        $this->authenticate($context['doctor_user']);

        $this->postJson($this->writePath($context), ['due_on' => now()->addDays(7)->format('Y-m-d')])
            ->assertForbidden()
            ->assertJsonPath('reason', 'visit_closed');
    }

    public function test_a_day_already_past_is_refused(): void
    {
        $context = $this->context();
        $this->authenticate($context['doctor_user']);

        $this->postJson($this->writePath($context), ['due_on' => now()->subDay()->format('Y-m-d')])
            ->assertUnprocessable();
    }

    public function test_a_second_ask_replaces_the_first_and_a_moved_day_waits_again(): void
    {
        $context = $this->context();
        $this->authenticate($context['doctor_user']);

        $first = $this->postJson($this->writePath($context), ['due_on' => now()->addDays(7)->format('Y-m-d')])
            ->assertCreated();
        $followUp = (string) $first->json('id');

        // The doctor moves the day before anybody books it: the row is waiting again,
        // and there is still one row, not two.
        $this->authenticate($context['doctor_user']);
        $this->postJson($this->writePath($context), ['due_on' => now()->addDays(21)->format('Y-m-d')])
            ->assertCreated()
            ->assertJsonPath('id', $followUp)
            ->assertJsonPath('state', 'pending')
            ->assertJsonPath('contacted_at', null);

        $this->assertSame(1, DB::table('follow_ups')->where('provider_id', $context['provider'])->count());
    }

    public function test_a_row_rung_before_the_queue_was_one_list_still_waits(): void
    {
        $context = $this->context();
        $this->authenticate($context['doctor_user']);
        $followUp = (string) $this->postJson($this->writePath($context), ['due_on' => now()->addDays(5)->format('Y-m-d')])
            ->assertCreated()
            ->json('id');

        // What the old «اتكلمنا» step left behind: a row somebody rang and nobody booked.
        DB::table('follow_ups')->where('id', $followUp)->update(['state' => 'contacted']);

        $this->authenticate($this->supervisorFor($context['provider']));
        $queue = $this->getJson('/api/v1/providers/'.$context['provider'].'/follow-ups')->assertOk();

        $this->assertSame($followUp, (string) $queue->json('data.0.id'));
    }

    public function test_the_row_is_taken_by_one_employee_and_can_be_given_back(): void
    {
        $context = $this->context();
        $this->authenticate($context['doctor_user']);
        $followUp = (string) $this->postJson($this->writePath($context), ['due_on' => now()->addDays(3)->format('Y-m-d')])
            ->assertCreated()
            ->json('id');

        $first = $this->supervisorFor($context['provider']);
        $this->authenticate($first);
        $this->postJson($this->queuePath($context, $followUp, 'claim'))
            ->assertOk()
            ->assertJsonPath('claimed_by_user_id', $first);

        // The row is his: a second employee is refused rather than silently stealing it.
        $second = $this->supervisorFor($context['provider']);
        $this->authenticate($second);
        $this->postJson($this->queuePath($context, $followUp, 'claim'))->assertStatus(409);

        // Giving it back is the holder's, and only his.
        $this->deleteJson($this->queuePath($context, $followUp, 'claim'))->assertStatus(403);

        $this->authenticate($first);
        $this->deleteJson($this->queuePath($context, $followUp, 'claim'))
            ->assertOk()
            ->assertJsonPath('claimed_by_user_id', null);
    }

    public function test_the_booking_is_recorded_on_the_row(): void
    {
        $context = $this->context();
        $this->authenticate($context['doctor_user']);
        $followUp = (string) $this->postJson($this->writePath($context), ['due_on' => now()->addDays(7)->format('Y-m-d')])
            ->assertCreated()
            ->json('id');

        $supervisor = $this->supervisorFor($context['provider']);
        $this->authenticate($supervisor);

        // The doctor works the day the booking lands on: the guard reads his published
        // week, so the week has to say he is there before the visit can answer the row.
        $startsAt = now()->addDays(7)->format('Y-m-d').' 10:00:00';
        $offeringId = (string) DB::table('appointments')->where('id', $context['appointment'])->value('offering_id');
        $schedule = $this->makeSchedule($context['provider'], $offeringId);

        if (DB::table('doctor_schedule_rules')->where('schedule_id', $schedule)->count() === 0) {
            DB::table('doctor_schedule_rules')->insert([
                'id' => (string) Str::uuid(),
                'provider_id' => $context['provider'],
                'schedule_id' => $schedule,
                'weekday' => CarbonImmutable::parse($startsAt, 'UTC')->setTimezone('Africa/Cairo')->dayOfWeek,
                'local_start' => '00:00:00',
                'local_end' => '23:59:00',
            ]);
        }

        // The booking itself is the ordinary booking route; this names the visit it made.
        $booked = $this->makeAppointment(
            $context['provider'],
            $context['branch'],
            (string) DB::table('appointments')->where('id', $context['appointment'])->value('offering_id'),
            $context['doctor'],
            $context['patient'],
            null,
            $startsAt,
        );

        $this->postJson($this->queuePath($context, $followUp, 'booked'), ['appointment_id' => $booked])
            ->assertOk()
            ->assertJsonPath('state', 'booked')
            ->assertJsonPath('booked_appointment_id', $booked);

        // A booked row is the end of the queue: it cannot be dropped, and it cannot
        // become a second appointment.
        $this->postJson($this->queuePath($context, $followUp, 'cancelled'), ['reason' => 'المريض مش عايز'])
            ->assertStatus(409)
            ->assertJsonPath('reason', 'follow_up_already_booked');

        $this->postJson($this->queuePath($context, $followUp, 'booked'), ['appointment_id' => $context['appointment']])
            ->assertStatus(409)
            ->assertJsonPath('reason', 'follow_up_already_booked');

        // And it has left the working queue while staying in the record.
        $this->assertCount(0, (array) $this->getJson('/api/v1/providers/'.$context['provider'].'/follow-ups')->json('data'));
        $this->assertCount(1, (array) $this->getJson('/api/v1/providers/'.$context['provider'].'/follow-ups?state=booked')->json('data'));
    }

    public function test_a_booking_for_another_patient_cannot_answer_the_follow_up(): void
    {
        $context = $this->context();
        $this->authenticate($context['doctor_user']);
        $followUp = (string) $this->postJson($this->writePath($context), ['due_on' => now()->addDays(7)->format('Y-m-d')])
            ->assertCreated()
            ->json('id');

        $otherPatient = $this->makePatient($this->makeRegisteredPatient('+201000000922'));
        $wrong = $this->makeAppointment(
            $context['provider'],
            $context['branch'],
            (string) DB::table('appointments')->where('id', $context['appointment'])->value('offering_id'),
            $context['doctor'],
            $otherPatient,
            null,
        );

        $this->authenticate($this->supervisorFor($context['provider']));

        $this->postJson($this->queuePath($context, $followUp, 'booked'), ['appointment_id' => $wrong])
            ->assertStatus(422)
            ->assertJsonPath('reason', 'follow_up_other_patient');
    }

    public function test_the_queue_is_not_open_to_a_member_without_the_calls_capability(): void
    {
        $context = $this->context();
        $employee = $this->makeUser();
        $membership = $this->makeMembership($context['provider'], $employee);
        $this->makeCapabilityGrant($context['provider'], $membership, 'operations');

        $this->authenticate($employee);

        $this->getJson('/api/v1/providers/'.$context['provider'].'/follow-ups')->assertForbidden();
    }

    public function test_cancelling_needs_a_reason_and_keeps_it(): void
    {
        $context = $this->context();
        $this->authenticate($context['doctor_user']);
        $followUp = (string) $this->postJson($this->writePath($context), ['due_on' => now()->addDays(9)->format('Y-m-d')])
            ->assertCreated()
            ->json('id');

        $this->authenticate($this->supervisorFor($context['provider']));

        // «تمام الالغاء بسبب»: no reason, no cancellation.
        $this->postJson($this->queuePath($context, $followUp, 'cancelled'))
            ->assertStatus(422)
            ->assertJsonPath('reason', 'follow_up_cancel_reason_required');

        $this->postJson($this->queuePath($context, $followUp, 'cancelled'), ['reason' => '  المريض مسافر  '])
            ->assertOk()
            ->assertJsonPath('state', 'cancelled')
            ->assertJsonPath('cancel_reason', 'المريض مسافر');

        // It leaves the working queue and stays readable with the reason on it.
        $this->assertCount(0, (array) $this->getJson('/api/v1/providers/'.$context['provider'].'/follow-ups')->json('data'));
        $cancelled = (array) $this->getJson('/api/v1/providers/'.$context['provider'].'/follow-ups?state=cancelled')->json('data');
        $this->assertCount(1, $cancelled);
        $this->assertSame('المريض مسافر', $cancelled[0]['cancel_reason']);
    }

    /**
     * @param  array{provider: string, appointment: string}  $context
     */
    private function writePath(array $context): string
    {
        return '/api/v1/providers/'.$context['provider'].'/appointments/'.$context['appointment'].'/follow-ups';
    }

    /**
     * @param  array{provider: string}  $context
     */
    private function queuePath(array $context, string $followUp, string $action): string
    {
        return '/api/v1/providers/'.$context['provider'].'/follow-ups/'.$followUp.'/'.$action;
    }

    /** The token the API reads, with the guards forgotten so the switch takes effect. */
    private function authenticate(string $userId): void
    {
        $user = User::query()->findOrFail($userId);

        $this->app['auth']->forgetGuards();

        $this->withToken((string) $user->createToken('follow-up-api-test')->plainTextToken);
    }

    /** The centre's manager: the role and the grants the queue and its answers ask for. */
    private function supervisorFor(string $providerId): string
    {
        $userId = $this->makeUser();
        $membershipId = $this->makeMembership($providerId, $userId);

        DB::table('provider_role_assignments')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $providerId,
            'membership_id' => $membershipId,
            'role' => 'provider_supervisor',
            'status' => 'active',
            'starts_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach (['booking', 'calls', 'operations', 'staff'] as $capability) {
            DB::table('provider_capability_assignments')->insert([
                'id' => (string) Str::uuid(),
                'provider_id' => $providerId,
                'membership_id' => $membershipId,
                'capability' => $capability,
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return $userId;
    }
}
