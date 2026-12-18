<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

/**
 * Staff management is a supervisor's job, not every member's. This runs after
 * `provider.access`, so the caller is already a member of the provider; what it
 * adds is the role the authorization matrix reserves for staff assignments.
 */
final class EnsureProviderStaff
{
    public function handle(Request $request, Closure $next): Response
    {
        $providerId = $request->route('provider');

        abort_unless(is_string($providerId) && $providerId !== '', 404);

        Gate::authorize('provider_staff', [$providerId]);

        return $next($request);
    }
}
