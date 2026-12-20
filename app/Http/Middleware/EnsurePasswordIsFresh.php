<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Auth\AccountOnboarding;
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
 * The account owes two things before it is released: the number on it answers a code,
 * and the password the manager typed is replaced by one only the holder knows. Which of
 * the two is still owed rides along in the refusal as `next`, so a client is sent to the
 * step it missed rather than to a screen that refuses it too.
 *
 * The routes that clear the flag, end the session, or tell the client who it is signed in
 * as are exempt - a held account still has to be able to fix itself.
 */
final class EnsurePasswordIsFresh
{
    /** @var array<int, string> */
    private const EXEMPT = [
        'auth.password',
        'auth.onboarding.password',
        'auth.logout',
        'auth.me',
        'password.change',
        'onboarding',
        'logout',
    ];

    public function __construct(private readonly AccountOnboarding $onboarding) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && (bool) $user->password_change_required) {
            if ($request->routeIs(...self::EXEMPT)) {
                return $next($request);
            }

            $next = $this->onboarding->nextStep($user);
            $owesPhone = $next === AccountOnboarding::PHONE;

            if ($request->expectsJson() || $request->is('api', 'api/*', 'v1', 'v1/*')) {
                return response()->json([
                    'reason' => $owesPhone ? 'phone_unverified' : 'password_change_required',
                    'next' => $next,
                    'message' => $owesPhone
                        ? 'Confirm the mobile number on this account before using it.'
                        : 'Change the temporary password before using this account.',
                ], 403);
            }

            return redirect()->route($owesPhone ? 'onboarding' : 'password.change');
        }

        return $next($request);
    }
}
