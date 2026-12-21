<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A patient's number has to have proved itself before the account acts.
 *
 * Registering sends a code to the number over WhatsApp and only that code creates the
 * account, so users.phone_verified_at is set at the same moment the account is. This
 * middleware is the door that keeps an older or half-created account - one without
 * that proof - from booking a visit or editing the profile it books with.
 */
final class EnsurePhoneIsVerified
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User || $user->phone_verified_at === null) {
            return response()->json([
                'message' => 'لازم تأكد رقم الموبايل الأول قبل الحجز.',
                'reason' => 'phone_unverified',
                'phone_verified' => false,
            ], 403);
        }

        return $next($request);
    }
}
