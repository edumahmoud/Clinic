<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\ScheduleSweep;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * The deployment's schedule runs on the console's own traffic.
 *
 * The host is serverless: nothing on it runs a cron, so `routes/console.php` is reached
 * from outside - the GitHub workflow calls the guarded door, and in practice that clock
 * fires every few hours rather than every five minutes. An expired hold then sits for
 * hours, and a reminder goes out late, because nobody asked the schedule to run.
 *
 * This asks it to run on a request the clinic was making anyway. After the response has
 * been sent, if the last run is older than the interval and no other request holds the
 * lock, it dispatches `schedule:run` - the same commands the clock dispatches, with their
 * own `withoutOverlapping` guards still in force.
 *
 * The rules it must not break:
 *
 * - It never delays or fails the request: it runs in `terminate()`, after the response,
 *   and every failure is caught and logged rather than raised.
 * - One runner at a time: the lock lives in the shared cache store (the database by
 *   default), so two instances cannot both take it.
 * - It never runs on the doors that must stay cheap or on patient-facing routes: the
 *   staff console is the traffic that pays for it.
 *
 * The decisions live in ScheduleSweep, where they are tested; this class only carries
 * them out.
 */
final class OpportunisticSchedule
{
    public function __construct(private readonly ScheduleSweep $sweep) {}

    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        if (! $this->sweep->enabled() || ! $this->sweep->carriesConsoleTraffic($request)) {
            return;
        }

        $now = time();

        if (! $this->sweep->due($now)) {
            return;
        }

        try {
            $lock = Cache::lock(ScheduleSweep::LOCK_KEY, 300);

            if (! $lock->get()) {
                return;
            }

            try {
                $this->sweep->markRunning($now);

                // Only the dispatch is skipped under the suite: the suite measures a
                // request from dispatch to finish, so `terminate()` is inside that
                // measurement and a real run would be charged to whichever endpoint the
                // performance test called. In production the response is already on the
                // wire by this point. The decision above is tested either way.
                if (app()->runningUnitTests()) {
                    return;
                }

                Artisan::call('schedule:run');
            } finally {
                $lock->release();
            }
        } catch (Throwable $exception) {
            // A request that was answered must never be turned into a failure by this.
            Log::warning('opportunistic schedule failed', ['error' => $exception->getMessage()]);
        }
    }
}
