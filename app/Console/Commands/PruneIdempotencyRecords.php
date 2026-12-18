<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Removes idempotency records whose window has passed.
 *
 * The booking path already ignores an expired record and deletes it before writing a
 * new one for the same key, so this command is housekeeping: it keeps the table from
 * growing with keys nobody can replay.
 */
final class PruneIdempotencyRecords extends Command
{
    protected $signature = 'idempotency:prune {--days=0 : Also delete records that expired this many days ago}';

    protected $description = 'Delete expired booking idempotency records';

    public function handle(): int
    {
        $days = max(0, (int) $this->option('days'));
        $cutoff = now()->subDays($days);

        $deleted = DB::table('booking_idempotency_records')
            ->where('expires_at', '<=', $cutoff)
            ->delete();

        $this->info(sprintf('Deleted %d expired idempotency records.', $deleted));

        return self::SUCCESS;
    }
}
