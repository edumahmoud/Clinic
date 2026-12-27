<?php

declare(strict_types=1);

namespace Tests\Database;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * The scheduling schema refuses invalid state on its own: duplicate slots,
 * cross-tenant references, impossible time windows and unknown states are
 * rejected by MySQL, not by application code.
 */
final class SchedulingIntegrityTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_the_same_slot_cannot_exist_twice_for_an_offering(): void
    {
        [$provider, $branch, $offering] = $this->offering();

        $this->makeSlot($provider, $branch, $offering, 1, '2027-01-10 09:00:00');

        $this->expectException(QueryException::class);

        // Written straight to the table: the fixture is idempotent on purpose, and what
        // is under test here is the schema's own unique rule, not the fixture.
        DB::table('appointment_slots')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $provider,
            'branch_id' => $branch,
            'offering_id' => $offering,
            'schedule_version' => 1,
            'starts_at' => '2027-01-10 09:00:00',
            'ends_at' => '2027-01-10 09:30:00',
            'capacity' => 1,
            'status' => 'open',
        ]);
    }

    public function test_an_offering_cannot_bind_another_tenants_branch(): void
    {
        $providerA = $this->makeProvider();
        $providerB = $this->makeProvider();
        $branchOfB = $this->makeBranch($providerB, 'B-1');
        $serviceOfA = $this->makeService($providerA);
        $doctor = $this->makeDoctorProfile();

        $this->expectException(QueryException::class);

        $this->makeOffering($providerA, $branchOfB, $doctor, $serviceOfA);
    }

    public function test_a_slot_cannot_point_at_another_tenants_branch(): void
    {
        [$providerA, , $offeringA] = $this->offering();
        $providerB = $this->makeProvider();
        $branchOfB = $this->makeBranch($providerB, 'B-2');

        $this->expectException(QueryException::class);

        $this->makeSlot($providerA, $branchOfB, $offeringA, 1, '2027-01-11 09:00:00');
    }

    public function test_a_schedule_rule_must_end_after_it_starts(): void
    {
        [$provider, , $offering] = $this->offering();
        $schedule = $this->makeSchedule($provider, $offering);

        $this->expectException(QueryException::class);

        DB::table('doctor_schedule_rules')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $provider,
            'schedule_id' => $schedule,
            'weekday' => 1,
            'local_start' => '17:00:00',
            'local_end' => '09:00:00',
        ]);
    }

    public function test_an_unknown_slot_status_is_rejected(): void
    {
        [$provider, $branch, $offering] = $this->offering();

        $this->expectException(QueryException::class);

        DB::table('appointment_slots')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $provider,
            'branch_id' => $branch,
            'offering_id' => $offering,
            'schedule_version' => 1,
            'starts_at' => '2027-01-12 09:00:00',
            'ends_at' => '2027-01-12 09:30:00',
            'capacity' => 1,
            'status' => 'tentative',
        ]);
    }

    public function test_release_one_refuses_a_slot_capacity_above_one(): void
    {
        [$provider, $branch, $offering] = $this->offering();

        $this->expectException(QueryException::class);

        DB::table('appointment_slots')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $provider,
            'branch_id' => $branch,
            'offering_id' => $offering,
            'schedule_version' => 1,
            'starts_at' => '2027-01-13 09:00:00',
            'ends_at' => '2027-01-13 09:30:00',
            'capacity' => 4,
            'status' => 'open',
        ]);
    }

    public function test_a_doctor_can_hold_only_one_guard_row_per_service_date(): void
    {
        $doctor = $this->makeDoctorProfile();

        DB::table('doctor_schedule_guards')->insert([
            'doctor_profile_id' => $doctor,
            'service_date' => '2027-01-14',
        ]);

        $this->expectException(QueryException::class);

        DB::table('doctor_schedule_guards')->insert([
            'doctor_profile_id' => $doctor,
            'service_date' => '2027-01-14',
        ]);
    }

    public function test_a_schedule_version_is_unique_per_offering(): void
    {
        [$provider, , $offering] = $this->offering();
        $this->makeSchedule($provider, $offering, 1);

        $this->expectException(QueryException::class);

        // Inserted directly: the fixture returns the existing row for a version, so the
        // schema's own constraint is what this test is about.
        DB::table('doctor_schedules')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $provider,
            'offering_id' => $offering,
            'schedule_version' => 1,
            'timezone' => 'Africa/Cairo',
            'status' => 'published',
        ]);
    }

    /**
     * @return array{0: string, 1: string, 2: string}
     */
    private function offering(): array
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $service = $this->makeService($provider);
        $doctor = $this->makeDoctorProfile();
        $offering = $this->makeOffering($provider, $branch, $doctor, $service);

        return [$provider, $branch, $offering];
    }
}
