<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Notifications\OutboxDispatcher;
use Illuminate\Console\Command;

/**
 * Scheduled drain of the outbox: committed events become in-app notifications.
 *
 * Safe to run twice, and safe to run concurrently with itself: each row is taken
 * under a lock and marked processed in the transaction that delivered it.
 */
final class DispatchOutbox extends Command
{
    protected $signature = 'outbox:dispatch {--limit=200 : Maximum pending events to drain in this run}';

    protected $description = 'Deliver pending outbox events as in-app notifications';

    public function handle(OutboxDispatcher $dispatcher): int
    {
        $limit = (int) $this->option('limit');

        $result = $dispatcher->dispatch($limit > 0 ? $limit : 200);

        $this->info(sprintf(
            'Examined %d events, delivered %d, skipped %d, failed %d, quarantined %d.',
            $result['examined'],
            $result['delivered'],
            $result['skipped'],
            $result['failed'],
            $result['quarantined'],
        ));

        return self::SUCCESS;
    }
}
