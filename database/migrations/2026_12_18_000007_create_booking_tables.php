<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Booking: patients, appointments, their capacity reservations and the doctor
 * occupancy blocks that make overlap a database fact.
 *
 * The reservation is not a status on the appointment: the booking design keeps
 * the appointment lifecycle, the capacity claim and the payment obligation as
 * separate things. A reservation blocks a slot only while it is active, which is
 * expressed as a generated column so MySQL can enforce one active claim per slot
 * without partial indexes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('patients', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            // Nullable: a patient record can exist without a login, and a user can
            // only be linked to a patient through an approved dependent workflow.
            $table->char('user_id', 36)->nullable();
            $table->string('display_name', 255);
            $table->date('date_of_birth')->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('email', 254)->nullable();
            $table->string('locale', 10)->default('ar');
            $table->string('status', 20)->default('active');
            $table->dateTime('created_at', 6)->nullable();
            $table->dateTime('updated_at', 6)->nullable();

            $table->unique('user_id', 'patients_user_id_unique');
            $table->index('phone', 'patients_phone_index');
            $table->foreign('user_id', 'patients_user_id_foreign')
                ->references('id')
                ->on('users')
                ->nullOnDelete();
        });

        DB::statement(
            "ALTER TABLE `patients` ADD CONSTRAINT `patients_status_chk`
             CHECK (`status` IN ('active', 'inactive', 'merged'))"
        );

        Schema::create('appointments', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('provider_id', 36);
            $table->char('branch_id', 36);
            $table->char('patient_id', 36);
            $table->char('doctor_profile_id', 36);
            $table->char('offering_id', 36);
            $table->char('slot_id', 36)->nullable();
            $table->string('booking_mode', 20);
            $table->string('booking_channel', 20);
            $table->dateTime('starts_at', 6);
            $table->dateTime('ends_at', 6);
            $table->unsignedSmallInteger('duration_minutes');
            $table->bigInteger('price_minor');
            $table->char('currency', 3);
            $table->string('status', 20)->default('pending_approval');
            $table->string('cancellation_policy', 40)->nullable();
            $table->char('actor_user_id', 36)->nullable();
            $table->char('rescheduled_from_id', 36)->nullable();
            $table->dateTime('created_at', 6)->nullable();
            $table->dateTime('updated_at', 6)->nullable();

            $table->unique(['provider_id', 'id'], 'appointments_provider_id_id_unique');
            $table->index(['provider_id', 'status', 'starts_at'], 'appointments_status_start_index');
            $table->index(['provider_id', 'patient_id', 'starts_at'], 'appointments_patient_index');
            $table->index(['provider_id', 'doctor_profile_id', 'starts_at'], 'appointments_doctor_index');
            $table->index(['provider_id', 'branch_id', 'starts_at'], 'appointments_branch_index');

            $table->foreign(['provider_id', 'branch_id'], 'appointments_branch_foreign')
                ->references(['provider_id', 'id'])
                ->on('branches')
                ->restrictOnDelete();
            $table->foreign(['provider_id', 'offering_id'], 'appointments_offering_foreign')
                ->references(['provider_id', 'id'])
                ->on('doctor_service_branches')
                ->restrictOnDelete();
            $table->foreign(['provider_id', 'slot_id'], 'appointments_slot_foreign')
                ->references(['provider_id', 'id'])
                ->on('appointment_slots')
                ->restrictOnDelete();
            $table->foreign('patient_id', 'appointments_patient_foreign')
                ->references('id')
                ->on('patients')
                ->restrictOnDelete();
            $table->foreign('doctor_profile_id', 'appointments_doctor_foreign')
                ->references('id')
                ->on('doctor_profiles')
                ->restrictOnDelete();
            $table->foreign('actor_user_id', 'appointments_actor_foreign')
                ->references('id')
                ->on('users')
                ->nullOnDelete();
            // Self-reference: a reschedule chain keeps its parent, so the link is
            // restricted rather than nulled (nulling would also clear provider_id).
            $table->foreign(['provider_id', 'rescheduled_from_id'], 'appointments_rescheduled_foreign')
                ->references(['provider_id', 'id'])
                ->on('appointments')
                ->restrictOnDelete();
        });

        DB::statement(
            "ALTER TABLE `appointments` ADD CONSTRAINT `appointments_status_chk`
             CHECK (`status` IN ('pending_approval', 'awaiting_payment', 'confirmed', 'checked_in',
                 'in_progress', 'completed', 'rejected', 'cancelled_by_patient', 'cancelled_by_provider',
                 'cancelled_by_platform', 'no_show', 'expired'))"
        );
        DB::statement(
            "ALTER TABLE `appointments` ADD CONSTRAINT `appointments_mode_chk`
             CHECK (`booking_mode` IN ('instant', 'approval'))"
        );
        DB::statement(
            'ALTER TABLE `appointments` ADD CONSTRAINT `appointments_window_chk`
             CHECK (`ends_at` > `starts_at`)'
        );
        DB::statement(
            'ALTER TABLE `appointments` ADD CONSTRAINT `appointments_price_chk`
             CHECK (`price_minor` >= 0 AND `currency` = UPPER(`currency`) AND CHAR_LENGTH(`currency`) = 3)'
        );

        Schema::create('appointment_reservations', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('provider_id', 36);
            $table->char('appointment_id', 36);
            $table->char('slot_id', 36);
            $table->char('patient_id', 36);
            $table->char('requester_user_id', 36)->nullable();
            $table->string('state', 20)->default('active_hold');
            $table->dateTime('expires_at', 6)->nullable();
            $table->dateTime('created_at', 6)->nullable();
            $table->dateTime('updated_at', 6)->nullable();

            // Conditional uniqueness without partial indexes: only an active claim
            // exposes a slot id, so one slot can hold at most one live reservation
            // while released, expired and completed history is kept.
            $table->char('active_slot_id', 36)->nullable()->storedAs(
                "case when `state` in ('active_hold', 'active_approval_request', 'confirmed') then `slot_id` else null end"
            );

            $table->unique(['provider_id', 'id'], 'appointment_reservations_provider_id_id_unique');
            $table->unique('active_slot_id', 'appointment_reservations_active_slot_unique');
            $table->index(['provider_id', 'appointment_id'], 'appointment_reservations_appointment_index');
            $table->index(['provider_id', 'state', 'expires_at'], 'appointment_reservations_state_index');

            $table->foreign(['provider_id', 'appointment_id'], 'appointment_reservations_appointment_foreign')
                ->references(['provider_id', 'id'])
                ->on('appointments')
                ->cascadeOnDelete();
            $table->foreign(['provider_id', 'slot_id'], 'appointment_reservations_slot_foreign')
                ->references(['provider_id', 'id'])
                ->on('appointment_slots')
                ->restrictOnDelete();
            $table->foreign('patient_id', 'appointment_reservations_patient_foreign')
                ->references('id')
                ->on('patients')
                ->restrictOnDelete();
            $table->foreign('requester_user_id', 'appointment_reservations_requester_foreign')
                ->references('id')
                ->on('users')
                ->nullOnDelete();
        });

        DB::statement(
            "ALTER TABLE `appointment_reservations` ADD CONSTRAINT `appointment_reservations_state_chk`
             CHECK (`state` IN ('active_hold', 'active_approval_request', 'confirmed', 'released', 'expired', 'completed'))"
        );
        // Only the two waiting states carry a deadline.
        DB::statement(
            'ALTER TABLE `appointment_reservations` ADD CONSTRAINT `appointment_reservations_expiry_chk`
             CHECK ((`state` IN (\'active_hold\', \'active_approval_request\') AND `expires_at` IS NOT NULL)
                 OR (`state` NOT IN (\'active_hold\', \'active_approval_request\')))'
        );

        Schema::create('doctor_occupancy_blocks', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('doctor_profile_id', 36);
            $table->char('provider_id', 36);
            $table->char('appointment_id', 36);
            $table->dateTime('occupied_start', 6);
            $table->dateTime('occupied_end', 6);
            $table->string('status', 20)->default('active');
            $table->dateTime('created_at', 6)->nullable();
            $table->dateTime('updated_at', 6)->nullable();

            // One occupancy per appointment: a doctor cannot be booked twice for
            // the same visit, and the block is the row overlap checks read.
            $table->unique('appointment_id', 'doctor_occupancy_blocks_appointment_unique');
            $table->index(
                ['doctor_profile_id', 'status', 'occupied_start', 'occupied_end'],
                'doctor_occupancy_blocks_overlap_index'
            );
            $table->foreign('doctor_profile_id', 'doctor_occupancy_blocks_doctor_foreign')
                ->references('id')
                ->on('doctor_profiles')
                ->restrictOnDelete();
            $table->foreign(['provider_id', 'appointment_id'], 'doctor_occupancy_blocks_appointment_foreign')
                ->references(['provider_id', 'id'])
                ->on('appointments')
                ->cascadeOnDelete();
        });

        DB::statement(
            "ALTER TABLE `doctor_occupancy_blocks` ADD CONSTRAINT `doctor_occupancy_blocks_status_chk`
             CHECK (`status` IN ('active', 'released', 'completed'))"
        );
        DB::statement(
            'ALTER TABLE `doctor_occupancy_blocks` ADD CONSTRAINT `doctor_occupancy_blocks_window_chk`
             CHECK (`occupied_end` > `occupied_start`)'
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('doctor_occupancy_blocks');
        Schema::dropIfExists('appointment_reservations');
        Schema::dropIfExists('appointments');
        Schema::dropIfExists('patients');
    }
};
