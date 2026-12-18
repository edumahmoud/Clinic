<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

/**
 * Route guard for one provider capability: `provider.capability:finance`.
 *
 * A member of the provider is not enough — money and the appointment flow need the
 * capability that names them. The supervisor holds every capability by role.
 */
final class EnsureProviderCapability
{
    public function handle(Request $request, Closure $next, string $capability): Response
    {
        $providerId = $request->route('provider');

        abort_unless(is_string($providerId) && $providerId !== '', 404);

        Gate::authorize('provider_capability', [$providerId, $capability]);

        return $next($request);
    }
}
