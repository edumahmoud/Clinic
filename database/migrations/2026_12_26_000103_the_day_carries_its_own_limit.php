<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A day of the week names how many visits it takes.
 *
 * A clinic does not work every day the same length: Saturday is full, Friday is short, and
 * a doctor's own cap is one number for all of them. The number belongs to the day, on the
 * rule that says when that day is worked, and it is the branch's day because the week is
 * the doctor's in a branch.
 *
 * Empty means this day names no number: the doctor's own cap decides, and a doctor with
 * neither takes whatever the day's hours hold. Nothing is backfilled, so every day that
 * exists today keeps the behaviour it has now.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('doctor_schedule_rules', function (Blueprint $table): void {
            $table->unsignedSmallInteger('max_appointments')->nullable()->after('duration_minutes');
        });

        DB::statement(
            'ALTER TABLE `doctor_schedule_rules` ADD CONSTRAINT `doctor_schedule_rules_max_appointments_chk`
             CHECK (`max_appointments` IS NULL OR (`max_appointments` BETWEEN 1 AND 200))'
        );
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE `doctor_schedule_rules` DROP CONSTRAINT `doctor_schedule_rules_max_appointments_chk`');

        Schema::table('doctor_schedule_rules', function (Blueprint $table): void {
            $table->dropColumn('max_appointments');
        });
    }
};
