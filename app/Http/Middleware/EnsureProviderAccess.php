<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

/**
 * Route-level tenant guard. It authorises the `provider_access` gate against the
 * provider identifier in the route, so a request can never act on a provider the
 * authenticated user has no active membership in.
 */
final class EnsureProviderAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $providerId = $request->route('provider');

        abort_unless(is_string($providerId) && $providerId !== '', 404);

        Gate::authorize('provider_access', [$providerId]);

        return $next($request);
    }
}
