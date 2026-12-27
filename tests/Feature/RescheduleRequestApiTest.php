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
 * A patient moving their visit is a request the centre answers.
 *
 * The rules: the app asks and the visit does not move; the centre's queue shows who is
 * waiting; approving is what moves the visit and tells the patient the new time; a
 * rejection leaves the original time standing and says so.
 */
final class RescheduleRequestApiTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    /**
     * @return array{provider: string, branch: string, offering: string, doctor: string, visit: string, slot: string, patientUser: string, patient: string}
     */
    private function visitToMove(): array
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $doctor = $this->makeDoctorProfile($this->makeUser());
        $offering = $this->makeOffering($provider, $branch, $doctor, $this->makeService($provider));
        $version = 1;
        $this->makeSchedule($provider, $offering, $version);

        $current = $this->makeSlot($provider, $branch, $offering, $version, '2027-04-05 09:00:00');
        $wanted = $this->makeSlot($provider, $branch, $offering, $version, '2027-04-07 11:00:00');

        $patientUser = $this->makeRegisteredPatient('+201000000901');
        $patient = $this->makePatient($patientUser);
        $visit = $this->makeAppointment($provider, $branch, $offering, $doctor, $patient, $current, '2027-04-05 09:00:00');

        return compact('provider', 'branch', 'offering', 'doctor', 'visit', 'patientUser', 'patient') + ['slot' => $wanted];
    }

    public function test_asking_to_move_leaves_the_visit_where_it_is(): void
    {
        $fixture = $this->visitToMove();

        $this->authenticate($fixture['patientUser']);
        $this->postJson('/api/v1/appointments/'.$fixture['visit'].'/reschedule', ['slot_id' => $fixture['slot']])
            ->assertStatus(202)
            ->assertJsonPath('request.state', 'pending')
            ->assertJsonPath('appointment.starts_at', '2027-04-05 09:00:00.000000');

        // Nothing about the visit moved: same slot, same time, same status.
        $visit = (array) DB::table('appointments')->where('id', $fixture['visit'])->first(['slot_id', 'starts_at', 'status']);
        $this->assertSame('2027-04-05 09:00:00.000000', (string) $visit['starts_at']);
        $this->assertSame('confirmed', (string) $visit['status']);
        $this->assertNotSame($fixture['slot'], (string) $visit['slot_id']);

        // The slot the patient asked for is still free for anybody else.
        $this->assertSame('open', (string) DB::table('appointment_slots')->where('id', $fixture['slot'])->value('status'));
    }

    public function test_the_centre_sees_the_patient_waiting_in_its_queue(): void
    {
        $fixture = $this->visitToMove();

        $this->authenticate($fixture['patientUser']);
        $this->postJson('/api/v1/appointments/'.$fixture['visit'].'/reschedule', ['slot_id' => $fixture['slot']])->assertStatus(202);

        $supervisor = $this->supervisorFor($fixture['provider']);

        $this->authenticate($supervisor);
        $queue = $this->getJson('/api/v1/providers/'.$fixture['provider'].'/reschedule-requests')->assertOk();
        $queue->assertJsonCount(1, 'data');
        $queue->assertJsonPath('data.0.appointment_id', $fixture['visit']);
        $queue->assertJsonPath('data.0.requested_starts_at', '2027-04-07 11:00:00.000000');
        $queue->assertJsonPath('data.0.current_starts_at', '2027-04-05 09:00:00.000000');
    }

    public function test_approving_moves_the_visit_and_clears_the_request(): void
    {
        $fixture = $this->visitToMove();

        $this->authenticate($fixture['patientUser']);
        $requestId = (string) $this->postJson('/api/v1/appointments/'.$fixture['visit'].'/reschedule', ['slot_id' => $fixture['slot']])
            ->assertStatus(202)
            ->json('request.id');

        $supervisor = $this->supervisorFor($fixture['provider']);

        $this->authenticate($supervisor);
        $this->postJson('/api/v1/providers/'.$fixture['provider'].'/reschedule-requests/'.$requestId.'/approve')
            ->assertOk()
            ->assertJsonPath('state', 'approved');

        $this->assertSame('2027-04-07 11:00:00.000000', (string) DB::table('appointments')->where('id', $fixture['visit'])->value('starts_at'));
        // The new slot is held, not booked: the visit it now holds is محجوز until
        // somebody rings the patient, which is the rule for every move nobody confirmed.
        $this->assertSame('held', (string) DB::table('appointment_slots')->where('id', $fixture['slot'])->value('status'));

        // The move is on the record like any other move.
        $this->assertGreaterThanOrEqual(1, DB::table('appointment_status_history')
            ->where('appointment_id', $fixture['visit'])->count());

        // And it is off the queue.
        $this->getJson('/api/v1/providers/'.$fixture['provider'].'/reschedule-requests')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_rejecting_keeps_the_original_time_and_tells_the_patient(): void
    {
        $fixture = $this->visitToMove();

        $this->authenticate($fixture['patientUser']);
        $requestId = (string) $this->postJson('/api/v1/appointments/'.$fixture['visit'].'/reschedule', ['slot_id' => $fixture['slot']])
            ->assertStatus(202)
            ->json('request.id');

        $supervisor = $this->supervisorFor($fixture['provider']);

        $this->authenticate($supervisor);
        $this->postJson('/api/v1/providers/'.$fixture['provider'].'/reschedule-requests/'.$requestId.'/reject', ['note' => 'الدكتور مش متاح'])
            ->assertOk()
            ->assertJsonPath('state', 'rejected');

        // The visit is exactly where it was, and the slot the patient wanted is still free.
        $this->assertSame('2027-04-05 09:00:00.000000', (string) DB::table('appointments')->where('id', $fixture['visit'])->value('starts_at'));
        $this->assertSame('open', (string) DB::table('appointment_slots')->where('id', $fixture['slot'])->value('status'));

        // The patient is told, without having to open the app to find out.
        $this->assertSame(1, DB::table('outbox_events')
            ->where('event_type', 'appointment.reschedule_declined')
            ->where('aggregate_id', $fixture['visit'])->count());
        $this->assertSame(1, DB::table('notifications')
            ->where('user_id', $fixture['patientUser'])->count());
    }

    public function test_a_request_is_answered_once(): void
    {
        $fixture = $this->visitToMove();

        $this->authenticate($fixture['patientUser']);
        $requestId = (string) $this->postJson('/api/v1/appointments/'.$fixture['visit'].'/reschedule', ['slot_id' => $fixture['slot']])
            ->json('request.id');

        $supervisor = $this->supervisorFor($fixture['provider']);
        $this->authenticate($supervisor);

        $this->postJson('/api/v1/providers/'.$fixture['provider'].'/reschedule-requests/'.$requestId.'/reject')->assertOk();
        $this->postJson('/api/v1/providers/'.$fixture['provider'].'/reschedule-requests/'.$requestId.'/approve')->assertStatus(409);
    }

    public function test_the_queue_is_not_open_to_a_member_without_the_calls_capability(): void
    {
        $fixture = $this->visitToMove();
        $employee = $this->makeUser();
        $membership = $this->makeMembership($fixture['provider'], $employee);
        $this->makeCapabilityGrant($fixture['provider'], $membership, 'operations');

        $this->authenticate($employee);
        $this->getJson('/api/v1/providers/'.$fixture['provider'].'/reschedule-requests')->assertForbidden();
    }

    /** The token the API reads, with the guards forgotten so the switch takes effect. */
    private function authenticate(string $userId): void
    {
        $user = User::query()->findOrFail($userId);

        $this->app['auth']->forgetGuards();

        $this->withToken((string) $user->createToken('reschedule-request-test')->plainTextToken);
    }

    /** The centre's manager, with the grants the queue and its answers ask for. */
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
                'source' => 'role_default',
                'status' => 'active',
                'starts_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return $userId;
    }
}
