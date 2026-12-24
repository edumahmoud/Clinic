<?php

declare(strict_types=1);

namespace App\Http\Middleware;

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
 * lock, it dispatches `schedule:run` - the same five commands the clock dispatches, with
 * their own `withoutOverlapping` guards still in force.
 *
 * The rules it must not break:
 *
 * - It never delays or fails the request: it runs in `terminate()`, after the response,
 *   and every failure is caught and logged rather than raised.
 * - One runner at a time: the lock lives in the shared cache store (the database by
 *   default), so two instances cannot both take it, and the interval is written only by
 *   the instance that holds it.
 * - It never runs on the doors that must stay cheap or on patient-facing routes: the
 *   staff console is the traffic that pays for it, and the auth doors answer in
 *   milliseconds on purpose.
 */
final class OpportunisticSchedule
{
    private const LAST_RUN_KEY = 'schedule:opportunistic:last-run';

    private const LOCK_KEY = 'schedule:opportunistic:lock';

    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        if (! config('schedule.opportunistic', true)) {
            return;
        }

        // The suite measures a request from dispatch to finish, and in a test process
        // `terminate()` is inside that measurement - so a sweep here would be charged to
        // whichever endpoint the performance test happened to call, and to its query
        // ceiling. In production the response is already on the wire by this point.
        if (app()->runningUnitTests()) {
            return;
        }

        if (! $this->isConsoleTraffic($request)) {
            return;
        }

        $interval = max(30, (int) config('schedule.opportunistic_interval_seconds', 60));

        try {
            $last = (int) Cache::get(self::LAST_RUN_KEY, 0);

            if ($last !== 0 && (time() - $last) < $interval) {
                return;
            }

            $lock = Cache::lock(self::LOCK_KEY, 300);

            if (! $lock->get()) {
                return;
            }

            try {
                // Written before the run, not after: a run that dies halfway must still
                // hold the interval, or the next request would try again immediately.
                Cache::put(self::LAST_RUN_KEY, time(), 3600);
                Artisan::call('schedule:run');
            } finally {
                $lock->release();
            }
        } catch (Throwable $exception) {
            // A request that was answered must never be turned into a failure by this.
            Log::warning('opportunistic schedule failed', ['error' => $exception->getMessage()]);
        }
    }

    /**
     * Only the staff console's calls.
     *
     * `providers/` is the console and the platform's own screens; the patient app, the
     * public marketplace, the auth doors and the internal clock's own door are all left
     * alone, so nothing here can slow a patient down or recurse into the schedule.
     */
    private function isConsoleTraffic(Request $request): bool
    {
        if ($request->isMethod('OPTIONS')) {
            return false;
        }

        $path = $request->path();

        foreach (['internal/', 'auth/', 'patient', 'marketplace'] as $excluded) {
            if (str_contains($path, $excluded)) {
                return false;
            }
        }

        return str_contains($path, 'providers/');
    }
}
