<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * `finance` and `operations` join the capability set.
 *
 * Money and the day's appointment flow were reachable by any active member. They now
 * need the capability that names them: finance for the ledger, operations for the
 * appointment list and its transitions. The provider supervisor holds everything.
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
             CHECK (`capability` IN ('finance', 'collection', 'clinical', 'staff', 'reports', 'operations'))"
        );
    }

    public function down(): void
    {
        DB::statement(
            'ALTER TABLE `provider_capability_assignments`
             DROP CONSTRAINT `provider_capability_assignments_capability_chk`'
        );

        DB::table('provider_capability_assignments')->whereIn('capability', ['finance', 'operations'])->delete();

        DB::statement(
            "ALTER TABLE `provider_capability_assignments`
             ADD CONSTRAINT `provider_capability_assignments_capability_chk`
             CHECK (`capability` IN ('finance', 'collection', 'clinical', 'staff', 'reports'))"
        );
    }
};
