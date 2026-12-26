<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A week belongs to a doctor in a branch, not to a doctor's service.
 *
 * The schedule hung off an offering - a doctor, one service, one branch - so a doctor with
 * two services in the same branch had two weeks for one branch, and a doctor with no
 * service had no week at all. A clinic keeps opening hours per branch, and the services a
 * doctor takes on are a separate question, so the week names its branch directly.
 *
 * `offering_id` becomes nullable for that reason: a week in a branch is a week whether or
 * not the doctor has been given a service there yet. The old unique key on
 * (provider, offering, version) stays as it is, so no row written before this breaks; the
 * new one says what the model now means.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('doctor_schedules', function (Blueprint $table): void {
            $table->char('branch_id', 36)->nullable()->after('provider_id');
            $table->char('offering_id', 36)->nullable()->change();

            $table->index(['provider_id', 'doctor_profile_id', 'branch_id'], 'doctor_schedules_doctor_branch_index');
            $table->unique(
                ['provider_id', 'doctor_profile_id', 'branch_id', 'schedule_version'],
                'doctor_schedules_doctor_branch_version_unique',
            );
            $table->foreign('branch_id', 'doctor_schedules_branch_foreign')
                ->references('id')->on('branches')->cascadeOnDelete();
        });

        // A week written before this migration knows its branch only through its offering.
        // MySQL allows several NULLs in a unique key, so this fills what it can and leaves
        // a week that names no branch alone.
        DB::statement(<<<'SQL'
            UPDATE doctor_schedules s
            JOIN doctor_service_branches o ON o.id = s.offering_id
            SET s.branch_id = o.branch_id
            WHERE s.branch_id IS NULL AND o.branch_id IS NOT NULL
        SQL);
    }

    public function down(): void
    {
        Schema::table('doctor_schedules', function (Blueprint $table): void {
            $table->dropForeign('doctor_schedules_branch_foreign');
            $table->dropUnique('doctor_schedules_doctor_branch_version_unique');
            $table->dropIndex('doctor_schedules_doctor_branch_index');
            $table->dropColumn('branch_id');
        });
    }
};
