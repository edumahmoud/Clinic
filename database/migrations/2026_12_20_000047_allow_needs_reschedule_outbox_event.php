<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * A suspended doctor's visits are moved, not erased, so the outbox carries one more
 * event: the patient is asked for a new time instead of finding a silent cancellation.
 */
return new class extends Migration
{
    private const WITH_EVENT = "ALTER TABLE `outbox_events` ADD CONSTRAINT `outbox_event_type_chk`
             CHECK (`event_type` IN (
                 'appointment.booked', 'appointment.cancelled', 'appointment.rescheduled',
                 'appointment.approved', 'appointment.rejected', 'appointment.checked_in',
                 'appointment.started', 'appointment.completed', 'appointment.no_show',
                 'appointment.needs_reschedule',
                 'payment.recorded', 'payment.refunded', 'obligation.voided',
                 'medical_record.written'
             ))";

    private const WITHOUT_EVENT = "ALTER TABLE `outbox_events` ADD CONSTRAINT `outbox_event_type_chk`
             CHECK (`event_type` IN (
                 'appointment.booked', 'appointment.cancelled', 'appointment.rescheduled',
                 'appointment.approved', 'appointment.rejected', 'appointment.checked_in',
                 'appointment.started', 'appointment.completed', 'appointment.no_show',
                 'payment.recorded', 'payment.refunded', 'obligation.voided',
                 'medical_record.written'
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
