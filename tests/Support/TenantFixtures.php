<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Real rows, inserted through the database, for integrity tests. Nothing here
 * fakes a query or a constraint: the tests exercise the MySQL schema itself.
 */
trait TenantFixtures
{
    protected function makeUser(): string
    {
        $id = (string) Str::uuid();

        DB::table('users')->insert([
            'id' => $id,
            'name' => 'Fixture User',
            'email' => Str::lower(Str::random(10)).'@example.test',
            'account_status' => 'active',
        ]);

        return $id;
    }

    protected function makeProvider(): string
    {
        $id = (string) Str::uuid();

        DB::table('providers')->insert([
            'id' => $id,
            'provider_type' => 'clinic',
            'legal_name' => 'Fixture Clinic LLC',
            'display_name' => 'Fixture Clinic',
            'country_code' => 'EG',
            'default_currency' => 'EGP',
            'status' => 'active',
        ]);

        return $id;
    }

    protected function makeBranch(string $providerId, string $code = 'MAIN'): string
    {
        $id = (string) Str::uuid();

        DB::table('branches')->insert([
            'id' => $id,
            'provider_id' => $providerId,
            'code' => $code,
            'name' => 'Fixture Branch',
            'country_code' => 'EG',
            'timezone' => 'Africa/Cairo',
            'status' => 'active',
        ]);

        return $id;
    }

    protected function makeMembership(string $providerId, string $userId): string
    {
        $id = (string) Str::uuid();

        DB::table('provider_memberships')->insert([
            'id' => $id,
            'provider_id' => $providerId,
            'user_id' => $userId,
            'status' => 'active',
        ]);

        return $id;
    }

    protected function makeDoctorProfile(?string $userId = null): string
    {
        $userId ??= $this->makeUser();
        $id = (string) Str::uuid();

        DB::table('doctor_profiles')->insert([
            'id' => $id,
            'user_id' => $userId,
            'license_number' => (string) random_int(1000000, 9999999),
            'verification_status' => 'verified',
            'verified_at' => now(),
        ]);

        return $id;
    }

    protected function makeService(string $providerId, string $code = 'CONSULT'): string
    {
        $id = (string) Str::uuid();

        DB::table('provider_services')->insert([
            'id' => $id,
            'provider_id' => $providerId,
            'service_code' => $code,
            'name' => 'Consultation',
            'default_duration_minutes' => 30,
            'status' => 'active',
        ]);

        return $id;
    }

    protected function makeOffering(string $providerId, string $branchId, string $doctorId, string $serviceId): string
    {
        $id = (string) Str::uuid();

        DB::table('doctor_service_branches')->insert([
            'id' => $id,
            'provider_id' => $providerId,
            'branch_id' => $branchId,
            'doctor_profile_id' => $doctorId,
            'provider_service_id' => $serviceId,
            'booking_mode' => 'instant',
            'duration_minutes' => 30,
            'price_minor' => 25000,
            'currency' => 'EGP',
            'collection_policy' => 'pay_at_clinic',
            'status' => 'active',
        ]);

        return $id;
    }

    protected function makeSchedule(string $providerId, string $offeringId, int $version = 1): string
    {
        $id = (string) Str::uuid();

        DB::table('doctor_schedules')->insert([
            'id' => $id,
            'provider_id' => $providerId,
            'offering_id' => $offeringId,
            'schedule_version' => $version,
            'timezone' => 'Africa/Cairo',
            'status' => 'published',
        ]);

        return $id;
    }

    protected function makeSlot(string $providerId, string $branchId, string $offeringId, int $version, string $startsAt): string
    {
        $id = (string) Str::uuid();

        DB::table('appointment_slots')->insert([
            'id' => $id,
            'provider_id' => $providerId,
            'branch_id' => $branchId,
            'offering_id' => $offeringId,
            'schedule_version' => $version,
            'starts_at' => $startsAt,
            'ends_at' => date('Y-m-d H:i:s', strtotime($startsAt) + 1800),
            'capacity' => 1,
            'status' => 'open',
        ]);

        return $id;
    }
}
