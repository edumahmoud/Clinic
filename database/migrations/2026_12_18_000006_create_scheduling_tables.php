<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Scheduling: published schedule versions, their weekly rules, exceptions, the
 * materialised slots, and the guard rows that serialize doctor occupancy.
 *
 * Table names follow docs/database/data-dictionary-v2.md. The guard table is the
 * one in docs/database/physical-database-design-v2.md §4.3: MySQL has no exclusion
 * constraint, so every occupancy mutation locks a stable (doctor, service date)
 * row first, and overlapping appointments become a lock-ordering problem instead
 * of a race.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('doctor_schedules', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('provider_id', 36);
            $table->char('offering_id', 36);
            $table->unsignedInteger('schedule_version');
            $table->string('timezone', 64)->default('Africa/Cairo');
            $table->dateTime('effective_from', 6)->nullable();
            $table->dateTime('effective_to', 6)->nullable();
            $table->string('status', 20)->default('draft');
            $table->char('created_by_user_id', 36)->nullable();
            $table->dateTime('created_at', 6)->nullable();
            $table->dateTime('updated_at', 6)->nullable();

            $table->unique(['provider_id', 'id'], 'doctor_schedules_provider_id_id_unique');
            $table->unique(
                ['provider_id', 'offering_id', 'schedule_version'],
                'doctor_schedules_offering_version_unique'
            );
            $table->foreign(['provider_id', 'offering_id'], 'doctor_schedules_offering_foreign')
                ->references(['provider_id', 'id'])
                ->on('doctor_service_branches')
                ->restrictOnDelete();
            $table->foreign('created_by_user_id', 'doctor_schedules_created_by_foreign')
                ->references('id')
                ->on('users')
                ->nullOnDelete();
        });

        DB::statement(
            "ALTER TABLE `doctor_schedules` ADD CONSTRAINT `doctor_schedules_status_chk`
             CHECK (`status` IN ('draft', 'published', 'retired'))"
        );
        DB::statement(
            'ALTER TABLE `doctor_schedules` ADD CONSTRAINT `doctor_schedules_effective_chk`
             CHECK (`effective_to` IS NULL OR `effective_from` IS NULL OR `effective_to` > `effective_from`)'
        );

        Schema::create('doctor_schedule_rules', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('provider_id', 36);
            $table->char('schedule_id', 36);
            $table->unsignedTinyInteger('weekday');
            $table->time('local_start');
            $table->time('local_end');
            $table->time('break_start')->nullable();
            $table->time('break_end')->nullable();
            $table->dateTime('created_at', 6)->nullable();
            $table->dateTime('updated_at', 6)->nullable();

            $table->unique(['provider_id', 'id'], 'doctor_schedule_rules_provider_id_id_unique');
            $table->index(['provider_id', 'schedule_id', 'weekday'], 'doctor_schedule_rules_lookup_index');
            $table->foreign(['provider_id', 'schedule_id'], 'doctor_schedule_rules_schedule_foreign')
                ->references(['provider_id', 'id'])
                ->on('doctor_schedules')
                ->cascadeOnDelete();
        });

        DB::statement(
            'ALTER TABLE `doctor_schedule_rules` ADD CONSTRAINT `doctor_schedule_rules_weekday_chk`
             CHECK (`weekday` BETWEEN 0 AND 6)'
        );
        DB::statement(
            'ALTER TABLE `doctor_schedule_rules` ADD CONSTRAINT `doctor_schedule_rules_window_chk`
             CHECK (`local_end` > `local_start`)'
        );
        DB::statement(
            'ALTER TABLE `doctor_schedule_rules` ADD CONSTRAINT `doctor_schedule_rules_break_chk`
             CHECK ((`break_start` IS NULL AND `break_end` IS NULL)
                 OR (`break_start` IS NOT NULL AND `break_end` IS NOT NULL AND `break_end` > `break_start`))'
        );

        Schema::create('schedule_exceptions', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('provider_id', 36);
            $table->char('schedule_id', 36);
            $table->string('exception_type', 20);
            $table->dateTime('starts_at', 6);
            $table->dateTime('ends_at', 6);
            $table->string('reason', 255)->nullable();
            $table->char('actor_user_id', 36)->nullable();
            // Default is "applies immediately": whether an exception needs approval
            // is a configuration decision (config/scheduling.php), and the schema
            // keeps the state so the workflow can change without a migration.
            $table->string('approval_state', 20)->default('approved');
            $table->dateTime('created_at', 6)->nullable();
            $table->dateTime('updated_at', 6)->nullable();

            $table->unique(['provider_id', 'id'], 'schedule_exceptions_provider_id_id_unique');
            $table->index(['provider_id', 'schedule_id', 'starts_at'], 'schedule_exceptions_lookup_index');
            $table->foreign(['provider_id', 'schedule_id'], 'schedule_exceptions_schedule_foreign')
                ->references(['provider_id', 'id'])
                ->on('doctor_schedules')
                ->cascadeOnDelete();
            $table->foreign('actor_user_id', 'schedule_exceptions_actor_foreign')
                ->references('id')
                ->on('users')
                ->nullOnDelete();
        });

        DB::statement(
            "ALTER TABLE `schedule_exceptions` ADD CONSTRAINT `schedule_exceptions_type_chk`
             CHECK (`exception_type` IN ('leave', 'closure', 'holiday', 'extra_hours', 'correction'))"
        );
        DB::statement(
            "ALTER TABLE `schedule_exceptions` ADD CONSTRAINT `schedule_exceptions_approval_chk`
             CHECK (`approval_state` IN ('pending', 'approved', 'rejected'))"
        );
        DB::statement(
            'ALTER TABLE `schedule_exceptions` ADD CONSTRAINT `schedule_exceptions_window_chk`
             CHECK (`ends_at` > `starts_at`)'
        );

        Schema::create('appointment_slots', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('provider_id', 36);
            $table->char('branch_id', 36);
            $table->char('offering_id', 36);
            $table->unsignedInteger('schedule_version');
            $table->dateTime('starts_at', 6);
            $table->dateTime('ends_at', 6);
            $table->unsignedTinyInteger('capacity')->default(1);
            $table->string('status', 20)->default('open');
            $table->char('generation_run_id', 36)->nullable();
            $table->dateTime('created_at', 6)->nullable();
            $table->dateTime('updated_at', 6)->nullable();

            $table->unique(['provider_id', 'id'], 'appointment_slots_provider_id_id_unique');
            // One slot per offering, schedule version and start instant.
            $table->unique(
                ['provider_id', 'offering_id', 'schedule_version', 'starts_at'],
                'appointment_slots_offering_start_unique'
            );
            $table->index(['provider_id', 'branch_id', 'starts_at'], 'appointment_slots_branch_start_index');
            $table->index(['provider_id', 'status', 'starts_at'], 'appointment_slots_status_start_index');
            $table->foreign(['provider_id', 'branch_id'], 'appointment_slots_branch_foreign')
                ->references(['provider_id', 'id'])
                ->on('branches')
                ->restrictOnDelete();
            $table->foreign(['provider_id', 'offering_id'], 'appointment_slots_offering_foreign')
                ->references(['provider_id', 'id'])
                ->on('doctor_service_branches')
                ->restrictOnDelete();
        });

        DB::statement(
            "ALTER TABLE `appointment_slots` ADD CONSTRAINT `appointment_slots_status_chk`
             CHECK (`status` IN ('open', 'held', 'booked', 'blocked', 'cancelled'))"
        );
        DB::statement(
            'ALTER TABLE `appointment_slots` ADD CONSTRAINT `appointment_slots_window_chk`
             CHECK (`ends_at` > `starts_at`)'
        );
        // Release one is capacity-one. Group sessions change this constraint, not
        // the schema shape.
        DB::statement(
            'ALTER TABLE `appointment_slots` ADD CONSTRAINT `appointment_slots_capacity_chk`
             CHECK (`capacity` = 1)'
        );

        Schema::create('doctor_schedule_guards', function (Blueprint $table): void {
            $table->char('doctor_profile_id', 36);
            $table->date('service_date');
            $table->dateTime('created_at', 6)->nullable();

            $table->primary(['doctor_profile_id', 'service_date'], 'doctor_schedule_guards_primary');
            $table->foreign('doctor_profile_id', 'doctor_schedule_guards_doctor_foreign')
                ->references('id')
                ->on('doctor_profiles')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('doctor_schedule_guards');
        Schema::dropIfExists('appointment_slots');
        Schema::dropIfExists('schedule_exceptions');
        Schema::dropIfExists('doctor_schedule_rules');
        Schema::dropIfExists('doctor_schedules');
    }
};
