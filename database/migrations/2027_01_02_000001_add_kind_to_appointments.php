<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What a visit is: an ordinary visit, or the follow-up a doctor asked for.
 *
 * A follow-up is a visit, not a catalogue service: it is linked to the visit before it,
 * it never carries the consultation's price, and its amount starts empty so the desk
 * writes it when the patient attends. The classification lives on the visit itself.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('appointments', function (Blueprint $table): void {
            $table->string('kind', 20)->default('visit')->after('booking_mode');
        });

        // The two things a visit can be, kept by the database rather than by hope. The
        // check is MySQL's; another engine keeps the column and the code's own rule.
        if (DB::getDriverName() === 'mysql') {
            DB::statement(
                "ALTER TABLE `appointments` ADD CONSTRAINT `appointments_kind_chk`
                 CHECK (`kind` IN ('visit', 'followup'))"
            );
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE `appointments` DROP CONSTRAINT `appointments_kind_chk`');
        }

        Schema::table('appointments', function (Blueprint $table): void {
            $table->dropColumn('kind');
        });
    }
};
