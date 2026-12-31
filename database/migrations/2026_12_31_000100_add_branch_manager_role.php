<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The branch manager: a role for the person who runs one branch.
 *
 * The centre asked for a manager of a branch beside the manager of the centre. The role
 * is the permission shape; what it opens is the owner's decision and is not written here,
 * so a branch manager created before that decision holds no capability of its own and
 * opens only what every member opens.
 *
 * The scope is the branch: a grant made for one branch never authorises another, which is
 * what `provider_role_assignments.branch_id` and the branch-scoped capability rows already
 * enforce.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE `provider_role_assignments` DROP CHECK `provider_role_assignments_role_chk`');

        DB::statement(
            "ALTER TABLE `provider_role_assignments` ADD CONSTRAINT `provider_role_assignments_role_chk`
             CHECK (`role` IN ('provider_supervisor', 'doctor', 'booking_employee', 'accountant', 'branch_manager'))"
        );
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE `provider_role_assignments` DROP CHECK `provider_role_assignments_role_chk`');

        DB::statement(
            "ALTER TABLE `provider_role_assignments` ADD CONSTRAINT `provider_role_assignments_role_chk`
             CHECK (`role` IN ('provider_supervisor', 'doctor', 'booking_employee', 'accountant'))"
        );
    }
};
