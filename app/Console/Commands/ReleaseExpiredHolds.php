<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Booking\HoldExpiry;
use Illuminate\Console\Command;

/**
 * Scheduled sweep: release holds whose deadline has passed.
 *
 * Safe to run twice, and safe to run concurrently with itself: every candidate is
 * re-checked under the doctor guard row before anything is written.
 */
final class ReleaseExpiredHolds extends Command
{
    protected $signature = 'bookings:release-expired-holds {--limit=200 : Maximum candidates to examine in this sweep}';

    protected $description = 'Release expired booking holds and return their slots to availability';

    public function handle(HoldExpiry $expiry): int
    {
        $limit = (int) $this->option('limit');

        $result = $expiry->releaseExpired($limit > 0 ? $limit : 200);

        $this->info(sprintf(
            'Examined %d holds, released %d, skipped %d.',
            $result['examined'],
            $result['released'],
            $result['skipped'],
        ));

        return self::SUCCESS;
    }
}
