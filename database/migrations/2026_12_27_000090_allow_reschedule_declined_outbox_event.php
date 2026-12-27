<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * A patient who asks for a new time is answered either way, so the constraint carries one
 * more event: the centre says no, and the patient is told their time stands instead of
 * waiting on a request nobody answered. Every other value stays where it was.
 */
return new class extends Migration
{
    private const WITH_EVENT = "ALTER TABLE `outbox_events` ADD CONSTRAINT `outbox_event_type_chk`
             CHECK (`event_type` IN (
                 'appointment.booked', 'appointment.cancelled', 'appointment.rescheduled',
                 'appointment.approved', 'appointment.rejected', 'appointment.checked_in',
                 'appointment.started', 'appointment.completed', 'appointment.no_show',
                 'appointment.needs_reschedule', 'appointment.reminder', 'appointment.on_its_day',
                 'appointment.desk_reminder', 'appointment.reschedule_declined',
                 'payment.recorded', 'payment.refunded', 'obligation.voided',
                 'medical_record.written', 'message.broadcast', 'campaign.offer'
             ))";

    private const WITHOUT_EVENT = "ALTER TABLE `outbox_events` ADD CONSTRAINT `outbox_event_type_chk`
             CHECK (`event_type` IN (
                 'appointment.booked', 'appointment.cancelled', 'appointment.rescheduled',
                 'appointment.approved', 'appointment.rejected', 'appointment.checked_in',
                 'appointment.started', 'appointment.completed', 'appointment.no_show',
                 'appointment.needs_reschedule', 'appointment.reminder', 'appointment.on_its_day',
                 'appointment.desk_reminder',
                 'payment.recorded', 'payment.refunded', 'obligation.voided',
                 'medical_record.written', 'message.broadcast', 'campaign.offer'
             ))";

    public function up(): void
    {
        DB::statement('ALTER TABLE `outbox_events` DROP CONSTRAINT `outbox_event_type_chk`');
        DB::statement(self::WITH_EVENT);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE `outbox_events` DROP CONSTRAINT `outbox_event_type_chk`');
        DB::statement(self::WITHOUT_EVENT);
    }
};
