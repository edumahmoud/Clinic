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
 * The centre moves a visit wherever it belongs, in either direction.
 *
 * The call centre's ordinary call is a patient who wants to come in earlier: the same
 * week, a day before, or two hours sooner the same day. Nothing in the API ever stopped
 * that - the picker on the desk only ever asked for times from the visit's own day on,
 * so the earlier ones were never on the screen. These are the moves the desk makes, and
 * the two it must not.
 */
final class RescheduleEarlierApiTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_the_desk_moves_a_visit_to_an_earlier_day(): void
    {
        $fixture = $this->visitAndTwoTimes('2027-05-12 11:00:00', '2027-05-11 09:00:00');

        $this->authenticate($this->deskAt($fixture['provider'], $fixture['branch']));

        $this->postJson(
            "/api/v1/providers/{$fixture['provider']}/appointments/{$fixture['visit']}/reschedule",
            ['slot_id' => $fixture['earlier']],
            ['Idempotency-Key' => 'earlier-day-'.Str::uuid()],
        )->assertCreated();

        $this->assertSame(
            '2027-05-11 09:00:00.000000',
            (string) DB::table('appointments')->where('id', $fixture['visit'])->value('starts_at'),
            'the visit moved a day back',
        );

        // The time it left is free again and the one it took is held by it.
        $this->assertSame('open', (string) DB::table('appointment_slots')->where('id', $fixture['current'])->value('status'));
        $this->assertSame('held', (string) DB::table('appointment_slots')->where('id', $fixture['earlier'])->value('status'));
    }

    public function test_the_desk_moves_a_visit_to_an_earlier_hour_the_same_day(): void
    {
        $fixture = $this->visitAndTwoTimes('2027-05-12 17:00:00', '2027-05-12 14:00:00');

        $this->authenticate($this->deskAt($fixture['provider'], $fixture['branch']));

        $this->postJson(
            "/api/v1/providers/{$fixture['provider']}/appointments/{$fixture['visit']}/reschedule",
            ['slot_id' => $fixture['earlier']],
            ['Idempotency-Key' => 'earlier-hour-'.Str::uuid()],
        )->assertCreated();

        $this->assertSame(
            '2027-05-12 14:00:00.000000',
            (string) DB::table('appointments')->where('id', $fixture['visit'])->value('starts_at'),
            'the visit moved three hours earlier',
        );
    }

    public function test_a_time_the_clock_has_passed_is_not_a_place_to_move_to(): void
    {
        $fixture = $this->visitAndTwoTimes('2027-05-12 11:00:00', '2027-05-10 09:00:00');

        // The slot is open, and it is behind us: neither is the point, the clock is.
        DB::table('appointment_slots')->where('id', $fixture['earlier'])->update([
            'starts_at' => now()->subDay()->toDateTimeString(),
            'ends_at' => now()->subDay()->addMinutes(30)->toDateTimeString(),
        ]);

        $this->authenticate($this->deskAt($fixture['provider'], $fixture['branch']));

        $this->postJson(
            "/api/v1/providers/{$fixture['provider']}/appointments/{$fixture['visit']}/reschedule",
            ['slot_id' => $fixture['earlier']],
            ['Idempotency-Key' => 'past-'.Str::uuid()],
        )->assertStatus(422);

        $this->assertSame(
            '2027-05-12 11:00:00.000000',
            (string) DB::table('appointments')->where('id', $fixture['visit'])->value('starts_at'),
            'a refused move leaves the visit where it is',
        );
    }

    public function test_a_time_another_patient_holds_is_not_a_place_to_move_to(): void
    {
        $fixture = $this->visitAndTwoTimes('2027-05-12 17:00:00', '2027-05-12 14:00:00');

        DB::table('appointment_slots')->where('id', $fixture['earlier'])->update(['status' => 'booked']);

        $this->authenticate($this->deskAt($fixture['provider'], $fixture['branch']));

        $this->postJson(
            "/api/v1/providers/{$fixture['provider']}/appointments/{$fixture['visit']}/reschedule",
            ['slot_id' => $fixture['earlier']],
            ['Idempotency-Key' => 'taken-'.Str::uuid()],
        )->assertStatus(409);

        $this->assertSame(
            '2027-05-12 17:00:00.000000',
            (string) DB::table('appointments')->where('id', $fixture['visit'])->value('starts_at'),
            'the visit stays where it was',
        );
    }

    public function test_a_cancelled_visit_is_not_moved(): void
    {
        $fixture = $this->visitAndTwoTimes('2027-05-12 17:00:00', '2027-05-12 14:00:00');

        DB::table('appointments')->where('id', $fixture['visit'])->update(['status' => 'cancelled_by_patient']);

        $this->authenticate($this->deskAt($fixture['provider'], $fixture['branch']));

        $this->postJson(
            "/api/v1/providers/{$fixture['provider']}/appointments/{$fixture['visit']}/reschedule",
            ['slot_id' => $fixture['earlier']],
            ['Idempotency-Key' => 'cancelled-'.Str::uuid()],
        )->assertStatus(409);

        $this->assertSame(
            '2027-05-12 17:00:00.000000',
            (string) DB::table('appointments')->where('id', $fixture['visit'])->value('starts_at'),
        );
    }

    /**
     * A visit at one time, and a second time it may move to - either earlier the same day
     * or the day before.
     *
     * @return array<string, string>
     */
    private function visitAndTwoTimes(string $visitAt, string $moveTo): array
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $doctor = $this->makeDoctorProfile($this->makeUser());
        $offering = $this->makeOffering($provider, $branch, $doctor, $this->makeService($provider));
        $version = 1;
        $this->makeSchedule($provider, $offering, $version);

        $current = $this->makeSlot($provider, $branch, $offering, $version, $visitAt);
        $earlier = $this->makeSlot($provider, $branch, $offering, $version, $moveTo);

        $patientUser = $this->makeRegisteredPatient('+201000000931');
        $patient = $this->makePatient($patientUser);
        $visit = $this->makeAppointment($provider, $branch, $offering, $doctor, $patient, $current, $visitAt);

        return [
            'provider' => $provider,
            'branch' => $branch,
            'visit' => $visit,
            'current' => $current,
            'earlier' => $earlier,
        ];
    }

    /** A member of the centre who takes bookings, granted on the branch. */
    private function deskAt(string $providerId, string $branchId): string
    {
        $userId = $this->makeUser();
        $membershipId = $this->makeMembership($providerId, $userId);

        DB::table('provider_role_assignments')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $providerId,
            'membership_id' => $membershipId,
            'role' => 'booking_employee',
            'branch_id' => $branchId,
            'status' => 'active',
            'starts_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach (['booking', 'calls', 'operations'] as $capability) {
            DB::table('provider_capability_assignments')->insert([
                'id' => (string) Str::uuid(),
                'provider_id' => $providerId,
                'membership_id' => $membershipId,
                'capability' => $capability,
                'source' => 'role_default',
                'branch_id' => $branchId,
                'status' => 'active',
                'starts_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return $userId;
    }

    private function authenticate(string $userId): void
    {
        $user = User::query()->findOrFail($userId);

        $this->app['auth']->forgetGuards();

        $this->withToken((string) $user->createToken('reschedule-earlier-test')->plainTextToken);
    }
}
