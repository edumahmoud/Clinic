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
}
