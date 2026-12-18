<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\FeatureGate;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Refuses the request while the named launch gate is closed. The response is 503
 * because the feature exists in the codebase but is not available in this
 * release, and the body names the decision that is missing.
 */
final class EnsureGate
{
    public function handle(Request $request, Closure $next, string $gate): Response
    {
        abort_unless(FeatureGate::enabled($gate), 503, FeatureGate::message($gate));

        return $next($request);
    }
}
