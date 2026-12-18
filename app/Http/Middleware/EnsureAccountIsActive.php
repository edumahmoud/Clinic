<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A token is only as good as the account behind it.
 *
 * Signing in already refuses an account that is not active, but a token issued
 * while the account was active outlives that check. This runs on every
 * authenticated API request, so a suspended or closed account stops working on the
 * next request and its tokens are deleted rather than left to expire on their own.
 */
final class EnsureAccountIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null || $user->account_status === 'active') {
            return $next($request);
        }

        $user->tokens()->delete();

        return response()->json([
            'message' => 'This account is not active.',
            'reason' => 'account_not_active',
        ], 401);
    }
}
