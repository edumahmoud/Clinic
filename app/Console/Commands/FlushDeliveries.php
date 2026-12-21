<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Auth\PatientCodeDispatcher;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * The safety net under the doors that hand out codes.
 *
 * Each door sends its own message inside its request, so a row here is a message that
 * request could not finish: the provider timed out, the process died, the box went
 * away. This runs every minute and sends what is waiting, then writes down anything
 * that has waited longer than a minute - that count is how the delay is measured
 * instead of guessed at.
 */
final class FlushDeliveries extends Command
{
    protected $signature = 'deliveries:flush';

    protected $description = 'Send the codes waiting in the outbox and report the ones that waited too long';

    public function handle(PatientCodeDispatcher $dispatcher): int
    {
        $flushed = $dispatcher->flush(0, (int) config('deliveries.flush_batch', 20));

        $this->info('sent '.$flushed['sent'].', failed '.$flushed['failed'].', claimed '.$flushed['claimed']);

        $stale = $dispatcher->stale(60);

        if ($stale !== []) {
            Log::warning('patient code deliveries waited too long', [
                'count' => count($stale),
                'oldest_seconds' => max(array_column($stale, 'waited_seconds')),
                'rows' => $stale,
            ]);

            $this->warn(count($stale).' deliveries waited more than a minute.');
        }

        return self::SUCCESS;
    }
}
