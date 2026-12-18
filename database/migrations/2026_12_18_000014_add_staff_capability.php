<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * `staff` joins the capability set (owner decision on Q-09, 18 Dec 2026): a
 * provider can delegate hiring and role changes without handing over finance,
 * collection or clinical work.
 *
 * The capability list lives in a CHECK constraint, so it is widened here rather
 * than left to application validation alone.
 *
 * Lock risk: ALTER TABLE on a small table; forward fix is another CHECK change.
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
             CHECK (`capability` IN ('finance', 'collection', 'clinical', 'staff'))"
        );
    }

    public function down(): void
    {
        DB::statement(
            'ALTER TABLE `provider_capability_assignments`
             DROP CONSTRAINT `provider_capability_assignments_capability_chk`'
        );

        DB::table('provider_capability_assignments')->where('capability', 'staff')->delete();

        DB::statement(
            "ALTER TABLE `provider_capability_assignments`
             ADD CONSTRAINT `provider_capability_assignments_capability_chk`
             CHECK (`capability` IN ('finance', 'collection', 'clinical'))"
        );
    }
};
