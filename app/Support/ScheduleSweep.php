<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Whether the schedule should run on this request.
 *
 * The decision is kept apart from the dispatch so it can be read and tested without
 * running anything: the middleware asks these questions, and only then calls
 * `schedule:run`. A gate that could not be exercised in a test would be the part of a
 * sweep-on-traffic design most able to take a clinic's traffic down.
 */
final class ScheduleSweep
{
    /** When the sweep last ran, in the shared cache: the interval is measured from it. */
    public const LAST_RUN_KEY = 'schedule:opportunistic:last-run';

    /** One runner at a time, across instances: the lock lives in the shared store. */
    public const LOCK_KEY = 'schedule:opportunistic:lock';

    /**
     * Paths that must never pay for the sweep.
     *
     * `internal/` is the clock's own door (running it from there would recurse), `auth/`
     * answers in milliseconds on purpose, and the patient app and the public marketplace
     * are not the console: a patient's request is the one thing this must never slow.
     */
    public const EXCLUDED_PATHS = ['internal/', 'auth/', 'patient', 'marketplace'];

    public function enabled(): bool
    {
        return (bool) config('schedule.opportunistic', true);
    }

    public function intervalSeconds(): int
    {
        return max(30, (int) config('schedule.opportunistic_interval_seconds', 60));
    }

    /** The staff console's own calls: `providers/` and nothing on the excluded list. */
    public function carriesConsoleTraffic(Request $request): bool
    {
        if ($request->isMethod('OPTIONS')) {
            return false;
        }

        $path = $request->path();

        foreach (self::EXCLUDED_PATHS as $excluded) {
            if (str_contains($path, $excluded)) {
                return false;
            }
        }

        return str_contains($path, 'providers/');
    }

    /** Is the last run old enough to allow another? Never run counts as due. */
    public function due(int $now): bool
    {
        $last = (int) Cache::get(self::LAST_RUN_KEY, 0);

        return $last === 0 || ($now - $last) >= $this->intervalSeconds();
    }

    /** Written before the run: a run that dies halfway must still hold the interval. */
    public function markRunning(int $now): void
    {
        Cache::put(self::LAST_RUN_KEY, $now, 3600);
    }
}
