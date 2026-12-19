<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One length for a doctor's visit, on the doctor.
 *
 * A visit is the doctor's time, not a property of the service: the same consultation
 * is the same twenty minutes whoever books it and whichever service name it carries.
 * The column is what slot generation steps by and what a booking is checked against.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('doctor_profiles', function (Blueprint $table): void {
            $table->unsignedSmallInteger('consultation_duration_minutes')
                ->nullable()
                ->after('photo_url');
        });

        DB::statement(
            'ALTER TABLE `doctor_profiles` ADD CONSTRAINT `doctor_profiles_duration_chk`
             CHECK (`consultation_duration_minutes` IS NULL
                 OR (`consultation_duration_minutes` BETWEEN 5 AND 240))'
        );
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE `doctor_profiles` DROP CONSTRAINT `doctor_profiles_duration_chk`');

        Schema::table('doctor_profiles', function (Blueprint $table): void {
            $table->dropColumn('consultation_duration_minutes');
        });
    }
};
