<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The accountant: a role that reads the centre's money and never moves it.
 *
 * The role column was checked against three values. A new role is a new value, and the
 * check is the only place that decides which roles exist, so it is widened here rather
 * than left to the screens to guess.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE `provider_role_assignments` DROP CHECK `provider_role_assignments_role_chk`');
        DB::statement(
            "ALTER TABLE `provider_role_assignments` ADD CONSTRAINT `provider_role_assignments_role_chk`
             CHECK (`role` IN ('provider_supervisor', 'doctor', 'booking_employee', 'accountant'))"
        );
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE `provider_role_assignments` DROP CHECK `provider_role_assignments_role_chk`');
        DB::statement(
            "ALTER TABLE `provider_role_assignments` ADD CONSTRAINT `provider_role_assignments_role_chk`
             CHECK (`role` IN ('provider_supervisor', 'doctor', 'booking_employee'))"
        );
    }
};
