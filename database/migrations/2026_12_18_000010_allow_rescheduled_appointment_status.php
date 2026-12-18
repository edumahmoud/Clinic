<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The appointment a reschedule replaces needs a terminal status of its own.
 *
 * The booking state machine lists no reschedule status, but the replaced
 * appointment must be terminal, must keep its history, and must not read as a
 * cancellation in reporting. `rescheduled` is that status, so the check
 * constraint grows by one value.
 */
return new class extends Migration
{
    private const STATUSES = "'pending_approval', 'awaiting_payment', 'confirmed', 'checked_in',
                 'in_progress', 'completed', 'rejected', 'cancelled_by_patient', 'cancelled_by_provider',
                 'cancelled_by_platform', 'no_show', 'expired', 'rescheduled'";

    public function up(): void
    {
        DB::statement('ALTER TABLE `appointments` DROP CHECK `appointments_status_chk`');
        DB::statement(
            'ALTER TABLE `appointments` ADD CONSTRAINT `appointments_status_chk`
             CHECK (`status` IN ('.self::STATUSES.'))'
        );
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE `appointments` DROP CHECK `appointments_status_chk`');
        DB::statement(
            "ALTER TABLE `appointments` ADD CONSTRAINT `appointments_status_chk`
             CHECK (`status` IN ('pending_approval', 'awaiting_payment', 'confirmed', 'checked_in',
                 'in_progress', 'completed', 'rejected', 'cancelled_by_patient', 'cancelled_by_provider',
                 'cancelled_by_platform', 'no_show', 'expired'))"
        );
    }
};
