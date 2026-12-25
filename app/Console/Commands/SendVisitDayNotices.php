<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Notifications\VisitDayNotices;
use Illuminate\Console\Command;

/**
 * The clock behind the morning notice. It queues; the outbox delivers.
 */
final class SendVisitDayNotices extends Command
{
    protected $signature = 'appointments:send-day-notices';

    protected $description = 'Queue the "your visit is today" notice for today\'s visits.';

    public function handle(VisitDayNotices $notices): int
    {
        $sent = $notices->sendDue();

        $this->info(count($sent).' day notice(s) queued.');

        return self::SUCCESS;
    }
}
