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
 * The tenant boundary is enforced by the schema, not only by application code.
 * Every assertion here runs against MySQL 8.4 / InnoDB.
 */
final class TenancyIntegrityTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_tenancy_tables_are_innodb_with_utf8mb4(): void
    {
        $tables = ['providers', 'branches', 'provider_memberships', 'provider_role_assignments', 'provider_capability_assignments', 'users', 'sessions'];

        foreach ($tables as $table) {
            $row = DB::selectOne(
                'select ENGINE as engine, TABLE_COLLATION as table_collation from information_schema.tables
                 where table_schema = database() and table_name = ?',
                [$table]
            );

            $this->assertNotNull($row, $table.' was not created');
            $this->assertSame('InnoDB', $row->engine, $table.' must be InnoDB');
            $this->assertStringStartsWith('utf8mb4', (string) $row->table_collation, $table.' must be utf8mb4');
        }
    }

    public function test_role_assignment_cannot_reference_another_tenants_membership(): void
    {
        $providerA = $this->makeProvider();
        $providerB = $this->makeProvider();
        $membershipInA = $this->makeMembership($providerA, $this->makeUser());

        $this->expectException(QueryException::class);

        DB::table('provider_role_assignments')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $providerB,
            'membership_id' => $membershipInA,
            'role' => 'booking_employee',
            'status' => 'active',
        ]);
    }

    public function test_role_assignment_cannot_reference_another_tenants_branch(): void
    {
        $providerA = $this->makeProvider();
        $providerB = $this->makeProvider();
        $branchInB = $this->makeBranch($providerB, 'BR-B');
        $membershipInA = $this->makeMembership($providerA, $this->makeUser());

        $this->expectException(QueryException::class);

        DB::table('provider_role_assignments')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $providerA,
            'membership_id' => $membershipInA,
            'role' => 'doctor',
            'branch_id' => $branchInB,
            'status' => 'active',
        ]);
    }

    public function test_branch_code_is_unique_inside_a_provider_and_reusable_across_providers(): void
    {
        $providerA = $this->makeProvider();
        $providerB = $this->makeProvider();

        $this->makeBranch($providerA, 'MAIN');
        $this->makeBranch($providerB, 'MAIN');

        $this->expectException(QueryException::class);

        $this->makeBranch($providerA, 'MAIN');
    }

    public function test_role_grant_is_unique_per_branch_scope(): void
    {
        $provider = $this->makeProvider();
        $membership = $this->makeMembership($provider, $this->makeUser());
        $branchOne = $this->makeBranch($provider, 'B1');
        $branchTwo = $this->makeBranch($provider, 'B2');

        DB::table('provider_role_assignments')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $provider,
            'membership_id' => $membership,
            'role' => 'booking_employee',
            'status' => 'active',
        ]);

        try {
            DB::table('provider_role_assignments')->insert([
                'id' => (string) Str::uuid(),
                'provider_id' => $provider,
                'membership_id' => $membership,
                'role' => 'booking_employee',
                'status' => 'active',
            ]);
            $this->fail('A duplicate provider-wide role grant was accepted.');
        } catch (QueryException) {
            // expected
        }

        foreach ([$branchOne, $branchTwo] as $branchId) {
            DB::table('provider_role_assignments')->insert([
                'id' => (string) Str::uuid(),
                'provider_id' => $provider,
                'membership_id' => $membership,
                'role' => 'booking_employee',
                'branch_id' => $branchId,
                'status' => 'active',
            ]);
        }

        $count = DB::table('provider_role_assignments')
            ->where('provider_id', $provider)
            ->where('role', 'booking_employee')
            ->count();

        $this->assertSame(3, $count);
    }

    public function test_membership_is_unique_per_provider_and_user(): void
    {
        $provider = $this->makeProvider();
        $user = $this->makeUser();

        $this->makeMembership($provider, $user);

        $this->expectException(QueryException::class);

        $this->makeMembership($provider, $user);
    }

    public function test_unknown_role_is_rejected_by_the_database(): void
    {
        $provider = $this->makeProvider();
        $membership = $this->makeMembership($provider, $this->makeUser());

        $this->expectException(QueryException::class);

        DB::table('provider_role_assignments')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $provider,
            'membership_id' => $membership,
            'role' => 'superuser',
            'status' => 'active',
        ]);
    }

    public function test_upper_case_email_is_rejected(): void
    {
        $this->expectException(QueryException::class);

        DB::table('users')->insert([
            'id' => (string) Str::uuid(),
            'name' => 'Fixture User',
            'email' => 'MixedCase@Example.test',
            'account_status' => 'pending',
        ]);
    }
}
