<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * How long the request took, and how much of it was the database.
 *
 * A slow screen asks one question first: is this the queries or the render? The answer
 * travels in a header the browser already understands, so no profiler is needed to ask.
 */
final class ServerTiming
{
    public function handle(Request $request, Closure $next): Response
    {
        $queries = 0;
        $databaseMs = 0.0;

        DB::listen(function ($query) use (&$queries, &$databaseMs): void {
            $queries++;
            $databaseMs += (float) $query->time;
        });

        $started = microtime(true);
        $response = $next($request);
        $totalMs = (microtime(true) - $started) * 1000;

        if ($response instanceof Response) {
            $response->headers->set('Server-Timing', sprintf(
                'app;dur=%.0f, db;dur=%.0f;desc="%d queries"',
                $totalMs,
                $databaseMs,
                $queries,
            ));
        }

        return $response;
    }
}
