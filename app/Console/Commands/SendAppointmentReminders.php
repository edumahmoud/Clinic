<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Notifications\AppointmentReminders;
use Illuminate\Console\Command;

/**
 * The clock behind the reminders. It queues; the outbox delivers.
 */
final class SendAppointmentReminders extends Command
{
    protected $signature = 'appointments:send-reminders';

    protected $description = 'Queue the reminders that have come due for upcoming visits.';

    public function handle(AppointmentReminders $reminders): int
    {
        $sent = $reminders->sendDue();

        $this->info(count($sent).' reminder(s) queued.');

        return self::SUCCESS;
    }
}
