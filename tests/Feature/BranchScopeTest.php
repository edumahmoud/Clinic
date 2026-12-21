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
 * A grant made for one branch authorises that branch and nothing else.
 *
 * The capability guard takes the branch the request is about, and the provider's
 * appointment list refuses to answer a branch-scoped member who did not say which
 * branch they mean.
 */
final class BranchScopeTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_a_branch_scoped_operations_grant_works_on_its_branch_only(): void
    {
        $provider = $this->makeProvider();
        $main = $this->makeBranch($provider, 'MAIN');
        $other = $this->makeBranch($provider, 'OTHER');
        $service = $this->makeService($provider);
        $doctor = $this->makeDoctorProfile();
        $offeringMain = $this->makeOffering($provider, $main, $doctor, $service);
        $offeringOther = $this->makeOffering($provider, $other, $doctor, $service);
        $patient = $this->makePatient();

        $appointmentMain = $this->makeAppointment($provider, $main, $offeringMain, $doctor, $patient, null);
        $appointmentOther = $this->makeAppointment($provider, $other, $offeringOther, $doctor, $patient, null);

        $desk = $this->makeUser();
        $membershipId = $this->makeMembership($provider, $desk);
        $this->grantCapabilityOnBranch($provider, $membershipId, 'operations', $main);

        $this->authenticate($desk);

        // Its own branch: allowed, and the list is that branch.
        $this->getJson("/api/v1/providers/{$provider}/appointments?branch_id={$main}")
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.branch_id', $main);

        $this->postJson("/api/v1/providers/{$provider}/appointments/{$appointmentMain}/check-in?branch_id={$main}")
            ->assertOk();

        // Another branch: refused, on the read and on the transition.
        $this->getJson("/api/v1/providers/{$provider}/appointments?branch_id={$other}")->assertForbidden();
        $this->postJson("/api/v1/providers/{$provider}/appointments/{$appointmentOther}/check-in?branch_id={$other}")
            ->assertForbidden();

        // A branch-scoped member must say which branch they are working in.
        $this->getJson("/api/v1/providers/{$provider}/appointments")
            ->assertForbidden()
            ->assertJsonPath('reason', 'branch_scope_required');
    }

    public function test_a_provider_wide_grant_reads_every_branch(): void
    {
        $provider = $this->makeProvider();
        $main = $this->makeBranch($provider, 'MAIN');
        $other = $this->makeBranch($provider, 'OTHER');
        $service = $this->makeService($provider);
        $doctor = $this->makeDoctorProfile();
        $patient = $this->makePatient();

        $this->makeAppointment($provider, $main, $this->makeOffering($provider, $main, $doctor, $service), $doctor, $patient, null);
        $this->makeAppointment($provider, $other, $this->makeOffering($provider, $other, $doctor, $service), $doctor, $patient, null);

        $desk = $this->makeUser();
        $membershipId = $this->makeMembership($provider, $desk);
        $this->makeCapabilityGrant($provider, $membershipId, 'operations');

        $this->authenticate($desk);

        $this->getJson("/api/v1/providers/{$provider}/appointments")
            ->assertOk()
            ->assertJsonPath('meta.total', 2);

        $this->getJson("/api/v1/providers/{$provider}/appointments?branch_id={$other}")
            ->assertOk()
            ->assertJsonPath('meta.total', 1);
    }

    public function test_a_member_without_operations_cannot_book_for_a_patient(): void
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $service = $this->makeService($provider);
        $doctor = $this->makeDoctorProfile();
        $offering = $this->makeOffering($provider, $branch, $doctor, $service);
        $slot = $this->makeSlot($provider, $branch, $offering, 1, '2027-10-05 09:00:00');
        $patient = $this->makePatient();

        $receptionist = $this->makeUser();
        $this->makeMembership($provider, $receptionist);
        $this->authenticate($receptionist);

        $this->postJson('/api/v1/appointments', [
            'slot_id' => $slot,
            'patient_id' => $patient,
        ], ['Idempotency-Key' => 'desk-no-operations'])
            ->assertForbidden();

        $this->assertSame(0, DB::table('appointments')->count());
    }

    public function test_a_desk_member_with_operations_books_for_a_patient(): void
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $service = $this->makeService($provider);
        $doctor = $this->makeDoctorProfile();
        $offering = $this->makeOffering($provider, $branch, $doctor, $service);
        $slot = $this->makeSlot($provider, $branch, $offering, 1, '2027-10-06 09:00:00');
        $patient = $this->makePatient();

        $receptionist = $this->makeUser();
        $membershipId = $this->makeMembership($provider, $receptionist);
        // Booking belongs to the `booking` grant; the desk's `operations` is what it
        // works the day with, not what it books with.
        $this->makeCapabilityGrant($provider, $membershipId, 'operations');
        $this->makeCapabilityGrant($provider, $membershipId, 'booking');
        $this->authenticate($receptionist);

        $this->postJson('/api/v1/appointments', [
            'slot_id' => $slot,
            'patient_id' => $patient,
        ], ['Idempotency-Key' => 'desk-operations'])
            ->assertCreated();
    }

    private function grantCapabilityOnBranch(string $providerId, string $membershipId, string $capability, string $branchId): void
    {
        DB::table('provider_capability_assignments')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $providerId,
            'membership_id' => $membershipId,
            'branch_id' => $branchId,
            'capability' => $capability,
            'status' => 'active',
            'starts_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function authenticate(string $userId): void
    {
        $user = User::query()->findOrFail($userId);

        $this->app['auth']->forgetGuards();

        $this->withToken((string) $user->createToken('branch-scope-test')->plainTextToken);
    }
}
