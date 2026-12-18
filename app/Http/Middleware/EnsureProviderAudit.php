<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

/**
 * The clinic's own audit trail is for its supervisor, and nobody else.
 *
 * Staff and doctors make the audited changes; reading who changed what is the
 * supervisor's job, so no capability opens this route.
 */
final class EnsureProviderAudit
{
    public function handle(Request $request, Closure $next): Response
    {
        $providerId = $request->route('provider');

        abort_unless(is_string($providerId) && $providerId !== '', 404);

        Gate::authorize('provider_audit', [$providerId]);

        return $next($request);
    }
}
