<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Notifications, in two parts.
 *
 * `outbox_events` is written in the same transaction as the change it describes, so
 * an event exists exactly when the change committed — a rolled-back booking leaves
 * no event behind. `notifications` is one delivery of an event to one person, which
 * is what the app reads. The delivery channel that comes later (email, SMS, push)
 * reads the same outbox rows; nothing here needs to change for it.
 *
 * Lock risk: new tables. Forward fix: additive only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('outbox_events', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('provider_id', 36)->nullable();
            $table->string('event_type', 60);
            $table->string('aggregate_type', 40);
            $table->char('aggregate_id', 36);
            $table->json('payload');
            // Resolved inside the writing transaction: who the event is for is a
            // fact of the moment it happened, not of when it is dispatched.
            $table->json('recipients');
            // The commit order of the events. Two events written in the same second
            // would otherwise have no order at all, and the inbox has to be newest
            // first.
            $table->unsignedBigInteger('sequence')->autoIncrement();
            $table->unique('sequence', 'outbox_sequence_unique');
            $table->dateTime('occurred_at', 6);
            $table->dateTime('available_at', 6);
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->dateTime('processed_at', 6)->nullable();
            $table->text('last_error')->nullable();
            $table->dateTime('created_at', 6)->nullable();

            $table->index(['processed_at', 'available_at'], 'outbox_pending_index');
            $table->index(['aggregate_type', 'aggregate_id'], 'outbox_aggregate_index');
            $table->foreign('provider_id', 'outbox_provider_foreign')
                ->references('id')
                ->on('providers')
                ->cascadeOnDelete();
        });

        DB::statement(
            "ALTER TABLE `outbox_events` ADD CONSTRAINT `outbox_event_type_chk`
             CHECK (`event_type` IN (
                 'appointment.booked', 'appointment.cancelled', 'appointment.rescheduled',
                 'appointment.approved', 'appointment.rejected', 'appointment.checked_in',
                 'appointment.started', 'appointment.completed', 'appointment.no_show',
                 'payment.recorded', 'payment.refunded', 'obligation.voided',
                 'medical_record.written'
             ))"
        );

        Schema::create('notifications', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('user_id', 36);
            $table->char('provider_id', 36)->nullable();
            $table->char('outbox_event_id', 36);
            $table->string('event_type', 60);
            $table->json('payload');
            $table->dateTime('read_at', 6)->nullable();
            $table->dateTime('created_at', 6)->nullable();

            // One notification per event and person: dispatching the same outbox row
            // twice cannot produce a second copy.
            $table->unique(['user_id', 'outbox_event_id'], 'notifications_user_event_unique');
            $table->index(['user_id', 'read_at', 'created_at'], 'notifications_inbox_index');

            $table->foreign('user_id', 'notifications_user_foreign')
                ->references('id')
                ->on('users')
                ->cascadeOnDelete();
            $table->foreign('outbox_event_id', 'notifications_event_foreign')
                ->references('id')
                ->on('outbox_events')
                ->cascadeOnDelete();
            $table->foreign('provider_id', 'notifications_provider_foreign')
                ->references('id')
                ->on('providers')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('outbox_events');
    }
};
