<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Reminders and broadcasts: the two ways the centre speaks without being asked.
 *
 * A reminder is sent once per visit and per interval, and the row here is what makes
 * that true: the scheduler may run every minute, and the unique key is the promise that
 * the patient does not hear the same reminder twice.
 *
 * A broadcast is the manager's own message. The row records who wrote it, for whom, and
 * how many people it reached, so the log is a fact and not a reconstruction.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('appointment_reminders', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('provider_id', 36);
            $table->char('appointment_id', 36);
            $table->unsignedSmallInteger('hours_before');
            $table->dateTime('sent_at', 6);
            $table->dateTime('created_at', 6)->nullable();

            $table->unique(['appointment_id', 'hours_before'], 'appointment_reminders_once');

            $table->foreign('provider_id', 'appointment_reminders_provider_foreign')
                ->references('id')
                ->on('providers')
                ->cascadeOnDelete();
            $table->foreign('appointment_id', 'appointment_reminders_appointment_foreign')
                ->references('id')
                ->on('appointments')
                ->cascadeOnDelete();
        });

        Schema::create('notification_broadcasts', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('provider_id', 36);
            $table->char('actor_user_id', 36)->nullable();
            $table->string('title', 160);
            $table->text('body');
            // all | patients | doctors | staff | appointments
            $table->string('audience', 30);
            $table->json('filters')->nullable();
            $table->unsignedInteger('recipient_count');
            $table->char('outbox_event_id', 36)->nullable();
            $table->dateTime('created_at', 6)->nullable();

            $table->index(['provider_id', 'created_at'], 'notification_broadcasts_index');

            $table->foreign('provider_id', 'notification_broadcasts_provider_foreign')
                ->references('id')
                ->on('providers')
                ->cascadeOnDelete();
        });

        // The outbox carries the reminder and the broadcast, so the check learns them.
        DB::statement('ALTER TABLE `outbox_events` DROP CONSTRAINT `outbox_event_type_chk`');
        DB::statement(
            "ALTER TABLE `outbox_events` ADD CONSTRAINT `outbox_event_type_chk`
             CHECK (`event_type` IN (
                 'appointment.booked', 'appointment.cancelled', 'appointment.rescheduled',
                 'appointment.approved', 'appointment.rejected', 'appointment.checked_in',
                 'appointment.started', 'appointment.completed', 'appointment.no_show',
                 'appointment.needs_reschedule', 'appointment.reminder',
                 'message.broadcast',
                 'payment.recorded', 'payment.refunded', 'obligation.voided',
                 'medical_record.written'
             ))"
        );

        Schema::table('providers', function (Blueprint $table): void {
            // Which reminders a centre sends, in hours before the visit. A centre that
            // wants one hour and a half-day says so here; an empty list sends none.
            $table->json('reminder_hours')->nullable()->after('logo_position');
        });
    }

    public function down(): void
    {
        Schema::table('providers', function (Blueprint $table): void {
            $table->dropColumn('reminder_hours');
        });

        DB::statement('ALTER TABLE `outbox_events` DROP CONSTRAINT `outbox_event_type_chk`');
        DB::statement(
            "ALTER TABLE `outbox_events` ADD CONSTRAINT `outbox_event_type_chk`
             CHECK (`event_type` IN (
                 'appointment.booked', 'appointment.cancelled', 'appointment.rescheduled',
                 'appointment.approved', 'appointment.rejected', 'appointment.checked_in',
                 'appointment.started', 'appointment.completed', 'appointment.no_show',
                 'appointment.needs_reschedule',
                 'payment.recorded', 'payment.refunded', 'obligation.voided',
                 'medical_record.written'
             ))"
        );

        Schema::dropIfExists('notification_broadcasts');
        Schema::dropIfExists('appointment_reminders');
    }
};
