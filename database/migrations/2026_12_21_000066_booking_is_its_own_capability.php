<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * `booking` joins the capability set: the one grant that lets a member book for a patient.
 *
 * The desk's role and the phone line's role are the same role - `booking_employee` - so a
 * role cannot tell them apart. A capability can: the centre's manager grants it to the
 * people who take bookings, and nobody holds it by default - not the reception desk, not
 * the supervisor, whose "everything by role" is a shortcut this grant deliberately does
 * not take.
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
             CHECK (`capability` IN ('finance', 'collection', 'clinical', 'staff', 'reports', 'operations', 'booking'))"
        );
    }

    public function down(): void
    {
        DB::statement(
            'ALTER TABLE `provider_capability_assignments`
             DROP CONSTRAINT `provider_capability_assignments_capability_chk`'
        );

        DB::table('provider_capability_assignments')->where('capability', 'booking')->delete();

        DB::statement(
            "ALTER TABLE `provider_capability_assignments`
             ADD CONSTRAINT `provider_capability_assignments_capability_chk`
             CHECK (`capability` IN ('finance', 'collection', 'clinical', 'staff', 'reports', 'operations'))"
        );
    }
};
