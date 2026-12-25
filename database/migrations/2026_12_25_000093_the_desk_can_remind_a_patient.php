<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The desk's «تذكير» is a message a patient can be told about, so the table must know it.
 *
 * The check constraint is the record of every event that may reach a patient: a new kind of
 * message is a new value here, and the table refusing an undeclared one is the point. This
 * adds the one event the reminder writes, and leaves every other value where it was.
 */
return new class extends Migration
{
    private const WITH_REMINDER = "ALTER TABLE `outbox_events` ADD CONSTRAINT `outbox_event_type_chk`
             CHECK (`event_type` IN (
                 'appointment.booked', 'appointment.cancelled', 'appointment.rescheduled',
                 'appointment.approved', 'appointment.rejected', 'appointment.checked_in',
                 'appointment.started', 'appointment.completed', 'appointment.no_show',
                 'appointment.needs_reschedule', 'appointment.reminder', 'appointment.on_its_day',
                 'appointment.desk_reminder',
                 'payment.recorded', 'payment.refunded', 'obligation.voided',
                 'medical_record.written', 'message.broadcast', 'campaign.offer'
             ))";

    private const WITHOUT_REMINDER = "ALTER TABLE `outbox_events` ADD CONSTRAINT `outbox_event_type_chk`
             CHECK (`event_type` IN (
                 'appointment.booked', 'appointment.cancelled', 'appointment.rescheduled',
                 'appointment.approved', 'appointment.rejected', 'appointment.checked_in',
                 'appointment.started', 'appointment.completed', 'appointment.no_show',
                 'appointment.needs_reschedule', 'appointment.reminder', 'appointment.on_its_day',
                 'payment.recorded', 'payment.refunded', 'obligation.voided',
                 'medical_record.written', 'message.broadcast', 'campaign.offer'
             ))";

    public function up(): void
    {
        DB::statement('ALTER TABLE `outbox_events` DROP CONSTRAINT `outbox_event_type_chk`');
        DB::statement(self::WITH_REMINDER);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE `outbox_events` DROP CONSTRAINT `outbox_event_type_chk`');
        DB::statement(self::WITHOUT_REMINDER);
    }
};
