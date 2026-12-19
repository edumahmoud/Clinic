<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Auth\PatientCodeDispatcher;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * An ordinary request drains the outbox when a message has waited long enough.
 *
 * The cron is the first chance to send; this is the second, for the minute it misses.
 * The auth doors are left alone: they answer in milliseconds on purpose, and a request
 * that waits on the provider is the latency the outbox exists to remove.
 */
final class FlushPendingDeliveries
{
    public function __construct(private readonly PatientCodeDispatcher $dispatcher) {}

    public function handle(Request $request, Closure $next): Response
    {
        $this->flushWhatIsWaiting($request);

        return $next($request);
    }

    private function flushWhatIsWaiting(Request $request): void
    {
        if (! config('deliveries.lazy_flush', true)) {
            return;
        }

        $path = $request->path();

        if (str_contains($path, 'auth/') || str_contains($path, 'internal/')) {
            return;
        }

        $after = max(1, (int) config('deliveries.pending_after_seconds', 10));
        $cutoff = now()->subSeconds($after);

        try {
            // One statement, not two: this check runs on every ordinary API request and
            // the endpoint query budgets are measured, so it must cost a single query.
            $waiting = DB::query()
                ->fromSub(
                    DB::table(PatientCodeDispatcher::REGISTRATION)
                        ->selectRaw('1 as waiting')
                        ->where('delivery_status', 'pending')
                        ->where('created_at', '<=', $cutoff)
                        ->unionAll(
                            DB::table(PatientCodeDispatcher::SIGN_IN)
                                ->selectRaw('1 as waiting')
                                ->where('delivery_status', 'pending')
                                ->where('created_at', '<=', $cutoff)
                        ),
                    'waiting_deliveries'
                )
                ->exists();

            if ($waiting) {
                $this->dispatcher->flush($after, 5);
            }
        } catch (Throwable $exception) {
            Log::warning('lazy delivery flush failed', ['error' => $exception->getMessage()]);
        }
    }
}
