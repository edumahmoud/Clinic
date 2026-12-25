<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The two events the engine sends that the table did not know about yet.
 *
 * The check constraint is the record of every event a patient can be told about. A new
 * message type is a new value here, which is why this is a migration and not a config: the
 * table refuses an event nobody has declared, and that refusal is the point.
 */
return new class extends Migration
{
    private const WITH_EVENTS = "ALTER TABLE `outbox_events` ADD CONSTRAINT `outbox_event_type_chk`
             CHECK (`event_type` IN (
                 'appointment.booked', 'appointment.cancelled', 'appointment.rescheduled',
                 'appointment.approved', 'appointment.rejected', 'appointment.checked_in',
                 'appointment.started', 'appointment.completed', 'appointment.no_show',
                 'appointment.needs_reschedule', 'appointment.reminder', 'appointment.on_its_day',
                 'payment.recorded', 'payment.refunded', 'obligation.voided',
                 'medical_record.written', 'message.broadcast', 'campaign.offer'
             ))";

    private const WITHOUT_EVENTS = "ALTER TABLE `outbox_events` ADD CONSTRAINT `outbox_event_type_chk`
             CHECK (`event_type` IN (
                 'appointment.booked', 'appointment.cancelled', 'appointment.rescheduled',
                 'appointment.approved', 'appointment.rejected', 'appointment.checked_in',
                 'appointment.started', 'appointment.completed', 'appointment.no_show',
                 'appointment.needs_reschedule', 'appointment.reminder',
                 'payment.recorded', 'payment.refunded', 'obligation.voided',
                 'medical_record.written', 'message.broadcast'
             ))";

    public function up(): void
    {
        DB::statement('ALTER TABLE `outbox_events` DROP CONSTRAINT `outbox_event_type_chk`');
        DB::statement(self::WITH_EVENTS);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE `outbox_events` DROP CONSTRAINT `outbox_event_type_chk`');
        DB::statement(self::WITHOUT_EVENTS);
    }
};
