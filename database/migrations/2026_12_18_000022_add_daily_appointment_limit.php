<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * How many appointments a doctor will see in one day.
 *
 * NULL means no limit, which is what every existing doctor keeps. The count is per
 * doctor and per branch-local day, so a doctor working at two branches in two
 * timezones is limited on each of their own days.
 *
 * Lock risk: nullable column on a small table. Forward fix: additive only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('doctor_profiles', function (Blueprint $table): void {
            $table->unsignedSmallInteger('daily_appointment_limit')->nullable()->after('verification_status');
        });

        DB::statement(
            'ALTER TABLE `doctor_profiles` ADD CONSTRAINT `doctor_profiles_daily_limit_chk`
             CHECK (`daily_appointment_limit` IS NULL OR `daily_appointment_limit` BETWEEN 1 AND 200)'
        );
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE `doctor_profiles` DROP CONSTRAINT `doctor_profiles_daily_limit_chk`');

        Schema::table('doctor_profiles', function (Blueprint $table) {
            $table->dropColumn('daily_appointment_limit');
        });
    }
};
