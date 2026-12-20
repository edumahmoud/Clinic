<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A doctor's Wednesday can be cut differently from their Monday.
 *
 * The rule that says "the doctor works 09:00-17:00 on Wednesday" now also says how long a
 * visit is that day, because a day of fillings is not a day of examinations. Empty means
 * the day inherits the doctor's own consultation length, which is what every existing rule
 * does today, so nothing already published changes meaning.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('doctor_schedule_rules', function (Blueprint $table): void {
            $table->unsignedSmallInteger('duration_minutes')->nullable()->after('local_end');
        });

        DB::statement(
            'ALTER TABLE `doctor_schedule_rules` ADD CONSTRAINT `doctor_schedule_rules_duration_chk`
             CHECK (`duration_minutes` IS NULL OR `duration_minutes` BETWEEN 5 AND 240)'
        );
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE `doctor_schedule_rules` DROP CONSTRAINT `doctor_schedule_rules_duration_chk`');

        Schema::table('doctor_schedule_rules', function (Blueprint $table): void {
            $table->dropColumn('duration_minutes');
        });
    }
};
