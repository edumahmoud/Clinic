<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * An account holding an administrator's temporary password reaches nothing else.
 *
 * The clinic manager who creates an account knows its first password. Until the member
 * replaces it, every route would be reachable by two people, so the flag the staff flow
 * sets is enforced here rather than left to a screen to honour: the API answers 403 with
 * a reason a client can act on, and a browser is sent to the one screen that clears it.
 *
 * The routes that clear the flag, end the session, or tell the client who it is signed in
 * as are exempt - a held account still has to be able to fix itself.
 */
final class EnsurePasswordIsFresh
{
    /** @var array<int, string> */
    private const EXEMPT = [
        'auth.password',
        'auth.logout',
        'auth.me',
        'password.change',
        'logout',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && (bool) $user->password_change_required) {
            if ($request->routeIs(...self::EXEMPT)) {
                return $next($request);
            }

            if ($request->expectsJson() || $request->is('api', 'api/*', 'v1', 'v1/*')) {
                return response()->json([
                    'reason' => 'password_change_required',
                    'message' => 'Change the temporary password before using this account.',
                ], 403);
            }

            return redirect()->route('password.change');
        }

        return $next($request);
    }
}
