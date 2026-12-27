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
 * Where a member works.
 *
 * A centre with more than one branch hires a receptionist into one of them. The grants a
 * hire writes name that branch, and every route that touches a visit asks the branch the
 * visit lives in - so the branch on the grant is the whole of the member's reach. This
 * screen moves that reach: one branch, several, or the whole centre.
 */
final class MemberBranchesApiTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_a_member_can_be_given_a_second_branch_and_keeps_the_job(): void
    {
        $provider = $this->makeProvider();
        $first = $this->makeBranch($provider, 'MAIN');
        $second = $this->makeBranch($provider, 'SECOND');

        $this->authenticate($this->supervisorFor($provider));

        $member = $this->postJson("/api/v1/providers/{$provider}/members", [
            'email' => 'desk@example.test',
            'name' => 'Desk Person',
            'password' => 'Passw0rd!2345',
            'role' => 'booking_employee',
            'preset' => 'reception',
            'branch_id' => $first,
        ])->assertCreated()->json();

        $membership = (string) $member['membership_id'];

        $this->assertSame([$first], $member['branch_ids'], 'the hire works at the branch it was hired into');
        $capabilities = $member['capabilities'];
        $this->assertContains('booking', $capabilities);

        $updated = $this->putJson("/api/v1/providers/{$provider}/members/{$membership}/branches", [
            'branch_ids' => [$first, $second],
        ])->assertOk()->json();

        $this->assertEqualsCanonicalizing([$first, $second], $updated['branch_ids']);
        $this->assertEqualsCanonicalizing($capabilities, $updated['capabilities'], 'the job is untouched by where it is worked');
        $this->assertSame($member['post'], $updated['post']);

        // One row per branch, and the branch the hire started at still has its own.
        $rows = DB::table('provider_capability_assignments')
            ->where('provider_id', $provider)
            ->where('membership_id', $membership)
            ->where('capability', 'booking')
            ->where('status', 'active')
            ->whereNull('revoked_at')
            ->pluck('branch_id')
            ->map(static fn ($id): string => (string) $id)
            ->all();

        $this->assertEqualsCanonicalizing([$first, $second], $rows);
    }

    public function test_a_branch_the_member_does_not_hold_refuses_the_booking(): void
    {
        $provider = $this->makeProvider();
        $mine = $this->makeBranch($provider, 'MAIN');
        $other = $this->makeBranch($provider, 'OTHER');

        $doctor = $this->makeDoctorProfile();
        $service = $this->makeService($provider);
        $here = $this->makeOffering($provider, $mine, $doctor, $service);
        $there = $this->makeOffering($provider, $other, $doctor, $service);

        $this->makeSchedule($provider, $here, 1);
        $this->makeSchedule($provider, $there, 1);

        $slotHere = $this->makeSlot($provider, $mine, $here, 1, '2027-06-02 09:00:00');
        $slotThere = $this->makeSlot($provider, $other, $there, 1, '2027-06-02 10:00:00');

        $this->authenticate($this->supervisorFor($provider));

        $patient = (string) $this->postJson("/api/v1/providers/{$provider}/patients", [
            'display_name' => 'مريض',
            'phone' => '+201000000999',
        ])->assertCreated()->json('patient.id');

        // The desk at one branch, with the booking grant written where the hire writes
        // it: on that branch.
        $this->authenticate($this->deskAt($provider, $mine));

        // The branch the member was hired into takes a booking.
        $booked = $this->postJson("/api/v1/providers/{$provider}/appointments", [
            'slot_id' => $slotHere,
            'patient_id' => $patient,
        ], ['Idempotency-Key' => 'branches-'.Str::uuid()]);

        $this->assertSame(201, $booked->status(), 'the desk books at its own branch: '.$booked->content());

        // The centre's other branch is not theirs: the desk there is somebody else's.
        $this->postJson("/api/v1/providers/{$provider}/appointments", [
            'slot_id' => $slotThere,
            'patient_id' => $patient,
        ], ['Idempotency-Key' => 'branches-'.Str::uuid()])
            ->assertForbidden();
    }

    public function test_a_branch_of_another_centre_is_not_found(): void
    {
        $provider = $this->makeProvider();
        $mine = $this->makeBranch($provider, 'MAIN');
        $elsewhere = $this->makeBranch($this->makeProvider(), 'MAIN');

        $this->authenticate($this->supervisorFor($provider));

        $membership = (string) $this->postJson("/api/v1/providers/{$provider}/members", [
            'email' => 'desk@example.test',
            'name' => 'Desk Person',
            'password' => 'Passw0rd!2345',
            'role' => 'booking_employee',
            'preset' => 'reception',
            'branch_id' => $mine,
        ])->assertCreated()->json('membership_id');

        $this->putJson("/api/v1/providers/{$provider}/members/{$membership}/branches", [
            'branch_ids' => [$mine, $elsewhere],
        ])->assertNotFound();

        $this->assertSame(
            [$mine],
            DB::table('provider_capability_assignments')
                ->where('provider_id', $provider)
                ->where('membership_id', $membership)
                ->where('status', 'active')
                ->whereNull('revoked_at')
                ->where('capability', 'booking')
                ->pluck('branch_id')
                ->map(static fn ($id): string => (string) $id)
                ->all(),
            'a refused request changes nothing',
        );
    }

    public function test_an_empty_list_puts_the_member_back_on_the_whole_centre(): void
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider, 'MAIN');

        $this->authenticate($this->supervisorFor($provider));

        $membership = (string) $this->postJson("/api/v1/providers/{$provider}/members", [
            'email' => 'desk@example.test',
            'name' => 'Desk Person',
            'password' => 'Passw0rd!2345',
            'role' => 'booking_employee',
            'preset' => 'reception',
            'branch_id' => $branch,
        ])->assertCreated()->json('membership_id');

        $member = $this->putJson("/api/v1/providers/{$provider}/members/{$membership}/branches", [
            'branch_ids' => [],
        ])->assertOk()->json();

        $this->assertSame([], $member['branch_ids'], 'no branch on the grant is the whole centre');

        $this->assertSame(
            0,
            DB::table('provider_capability_assignments')
                ->where('provider_id', $provider)
                ->where('membership_id', $membership)
                ->where('status', 'active')
                ->whereNull('revoked_at')
                ->whereNotNull('branch_id')
                ->count(),
            'the branch-scoped rows are gone',
        );
    }

    public function test_a_capability_edit_keeps_every_branch_the_member_works_at(): void
    {
        $provider = $this->makeProvider();
        $first = $this->makeBranch($provider, 'MAIN');
        $second = $this->makeBranch($provider, 'SECOND');

        $this->authenticate($this->supervisorFor($provider));

        $membership = (string) $this->postJson("/api/v1/providers/{$provider}/members", [
            'email' => 'desk@example.test',
            'name' => 'Desk Person',
            'password' => 'Passw0rd!2345',
            'role' => 'booking_employee',
            'preset' => 'reception',
            'branch_id' => $first,
        ])->assertCreated()->json('membership_id');

        $this->putJson("/api/v1/providers/{$provider}/members/{$membership}/branches", [
            'branch_ids' => [$first, $second],
        ])->assertOk();

        // A later edit of the member's own permissions reaches both branches, and does
        // not quietly widen them to the centre.
        $member = $this->patchJson("/api/v1/providers/{$provider}/members/{$membership}", [
            'capabilities' => ['booking', 'calls'],
        ])->assertOk()->json();

        $this->assertEqualsCanonicalizing([$first, $second], $member['branch_ids']);

        $rows = DB::table('provider_capability_assignments')
            ->where('provider_id', $provider)
            ->where('membership_id', $membership)
            ->where('capability', 'calls')
            ->where('status', 'active')
            ->whereNull('revoked_at')
            ->pluck('branch_id')
            ->map(static fn ($id): string => (string) $id)
            ->all();

        $this->assertEqualsCanonicalizing([$first, $second], $rows);
    }

    public function test_only_a_supervisor_moves_a_member_between_branches(): void
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider, 'MAIN');

        $this->authenticate($this->supervisorFor($provider));

        $membership = (string) $this->postJson("/api/v1/providers/{$provider}/members", [
            'email' => 'desk@example.test',
            'name' => 'Desk Person',
            'password' => 'Passw0rd!2345',
            'role' => 'booking_employee',
            'preset' => 'reception',
            'branch_id' => $branch,
        ])->assertCreated()->json('membership_id');

        $deskUser = (string) DB::table('provider_memberships')->where('id', $membership)->value('user_id');

        $this->authenticate($deskUser);

        $this->putJson("/api/v1/providers/{$provider}/members/{$membership}/branches", [
            'branch_ids' => [$branch],
        ])->assertForbidden();
    }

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

        // The supervisor's role carries the centre's work, exactly as a hire writes it.
        foreach (['booking', 'operations', 'finance', 'collection', 'reports', 'staff'] as $capability) {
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

    private function authenticate(string $userId): void
    {
        $user = User::query()->findOrFail($userId);

        $this->app['auth']->forgetGuards();

        $this->withToken((string) $user->createToken('member-branches-test')->plainTextToken);
    }

    /** A member of the centre who takes bookings, granted on one branch only. */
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

        foreach (['booking', 'calls'] as $capability) {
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
}
