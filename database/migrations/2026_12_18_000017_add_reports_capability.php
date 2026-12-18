<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * `reports` joins the capability set: a provider decides who may see its numbers,
 * separately from who may touch money or staff.
 *
 * Lock risk: ALTER TABLE on a small table. Forward fix: another CHECK change.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(
            'ALTER TABLE `provider_capability_assignments`
             DROP CONSTRAINT `provider_capability_assignments_capability_chk`'
        );

        DB::statement(
            "ALTER TABLE `provider_capability_assignments`
             ADD CONSTRAINT `provider_capability_assignments_capability_chk`
             CHECK (`capability` IN ('finance', 'collection', 'clinical', 'staff', 'reports'))"
        );
    }

    public function down(): void
    {
        DB::statement(
            'ALTER TABLE `provider_capability_assignments`
             DROP CONSTRAINT `provider_capability_assignments_capability_chk`'
        );

        DB::table('provider_capability_assignments')->where('capability', 'reports')->delete();

        DB::statement(
            "ALTER TABLE `provider_capability_assignments`
             ADD CONSTRAINT `provider_capability_assignments_capability_chk`
             CHECK (`capability` IN ('finance', 'collection', 'clinical', 'staff'))"
        );
    }
};
