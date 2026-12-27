<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A patient moving their visit is a request, not a move.
 *
 * The app can offer another time, but the visit stays where it is until a person in the
 * centre agrees: the desk and the call centre are the ones who know whether the doctor
 * can take it. One row per request keeps what was asked, what was decided, by whom and
 * when - so a rejected request is still on the record rather than a gap in the history.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('appointment_reschedule_requests', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('provider_id', 36);
            $table->char('appointment_id', 36);
            $table->char('patient_id', 36);
            $table->char('requested_by_user_id', 36)->nullable();
            $table->char('current_slot_id', 36)->nullable();
            $table->char('requested_slot_id', 36);
            $table->dateTime('current_starts_at', 6);
            $table->dateTime('requested_starts_at', 6);
            $table->string('state', 20)->default('pending');
            $table->char('decided_by_user_id', 36)->nullable();
            $table->dateTime('decided_at', 6)->nullable();
            $table->string('decision_note', 255)->nullable();
            $table->dateTime('created_at', 6)->nullable();
            $table->dateTime('updated_at', 6)->nullable();

            $table->index(['provider_id', 'state', 'created_at'], 'reschedule_requests_queue_index');
            $table->index(['provider_id', 'appointment_id'], 'reschedule_requests_appointment_index');

            $table->foreign('provider_id', 'reschedule_requests_provider_foreign')
                ->references('id')->on('providers')->restrictOnDelete();
            $table->foreign(['provider_id', 'appointment_id'], 'reschedule_requests_appointment_foreign')
                ->references(['provider_id', 'id'])->on('appointments')->cascadeOnDelete();
            $table->foreign(['provider_id', 'requested_slot_id'], 'reschedule_requests_slot_foreign')
                ->references(['provider_id', 'id'])->on('appointment_slots')->restrictOnDelete();
        });

        DB::statement(
            "ALTER TABLE `appointment_reschedule_requests` ADD CONSTRAINT `reschedule_requests_state_chk`
             CHECK (`state` IN ('pending', 'approved', 'rejected', 'withdrawn'))"
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('appointment_reschedule_requests');
    }
};
