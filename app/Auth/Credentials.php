<?php

declare(strict_types=1);

namespace App\Auth;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The one place that decides whether an email and a password sign someone in.
 *
 * The API and the web sign-in screen both come through here, so the rules are the
 * same in both: five attempts a minute per address and IP, the same message whether
 * the address or the password was wrong, and an inactive account refused after the
 * password is checked rather than before it.
 */
final class Credentials
{
    public function authenticate(string $email, string $password, ?string $ip): User
    {
        $key = 'auth:'.Str::lower($email).'|'.(string) $ip;

        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages([
                'email' => __('auth.throttle', ['seconds' => RateLimiter::availableIn($key)]),
            ])->status(429);
        }

        $user = User::query()->where('email', Str::lower($email))->first();

        if ($user === null || Hash::check($password, (string) $user->password) === false) {
            RateLimiter::hit($key, 60);

            throw ValidationException::withMessages([
                'email' => __('auth.failed'),
            ]);
        }

        if ($user->account_status !== 'active') {
            throw ValidationException::withMessages([
                'email' => __('auth.inactive'),
            ])->status(403);
        }

        RateLimiter::clear($key);

        return $user;
    }
}
