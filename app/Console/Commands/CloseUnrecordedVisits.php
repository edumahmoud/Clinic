<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Booking\UnrecordedVisits;
use Illuminate\Console\Command;

/**
 * The clock behind the automatic close. It writes the transition; the history records it.
 */
final class CloseUnrecordedVisits extends Command
{
    protected $signature = 'appointments:close-unrecorded';

    protected $description = 'Close, as a no-show, every visit whose window ran out with nothing recorded.';

    public function handle(UnrecordedVisits $visits): int
    {
        $closed = $visits->closeDue();

        $this->info(count($closed).' unrecorded visit(s) closed.');

        return self::SUCCESS;
    }
}
