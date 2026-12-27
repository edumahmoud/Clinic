<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Scheduling\WithdrawnWeekSlots;
use Illuminate\Console\Command;

/**
 * Scheduled sweep: close slots left on sale by a week that is no longer published.
 *
 * Safe to run twice: a closed slot is not a candidate the second time.
 */
final class CloseWithdrawnWeekSlots extends Command
{
    protected $signature = 'schedules:close-withdrawn-slots {--limit=500 : Maximum candidates to examine in this sweep}';

    protected $description = 'Cancel open slots whose schedule week is not published any more';

    public function handle(WithdrawnWeekSlots $slots): int
    {
        $limit = (int) $this->option('limit');

        $result = $slots->close($limit > 0 ? $limit : 500);

        $this->info(sprintf('Examined %d slots, closed %d.', $result['examined'], $result['closed']));

        return self::SUCCESS;
    }
}
