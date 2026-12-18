<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

/**
 * Reports are for people the provider gave the `reports` capability, or its
 * supervisor. It runs after `provider.access`, so the caller is already a member.
 */
final class EnsureProviderReports
{
    public function handle(Request $request, Closure $next): Response
    {
        $providerId = $request->route('provider');

        abort_unless(is_string($providerId) && $providerId !== '', 404);

        Gate::authorize('provider_reports', [$providerId]);

        return $next($request);
    }
}
