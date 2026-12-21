<?php

declare(strict_types=1);

namespace App\Auth;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Signing a patient in with their mobile number and the password they chose.
 *
 * The rules are the code door's rules, applied to a password:
 *
 * - one answer for every failure, so the endpoint never says whether a number has an
 *   account. A number nobody holds costs the same work as a wrong password: the hash
 *   is computed either way, so the response time is not an oracle either;
 * - attempts are counted per number and client address, and a correct password clears
 *   the count;
 * - an account that is not active is refused only after the password matches, so the
 *   refusal itself does not tell a stranger the account exists;
 * - an account holding a clinic role or a platform grant is refused here and told to
 *   use the web sign-in: the patient app is not a second, weaker door for staff.
 */
final class PatientPasswordLogin
{
    /** Five wrong passwords, then the number waits. */
    private const MAX_ATTEMPTS = 5;

    private const DECAY_SECONDS = 900;

    public function __construct(private readonly PatientLogin $codes) {}

    /**
     * @throws PatientLoginRefused
     */
    public function authenticate(string $phone, string $password, ?string $ip): User
    {
        $normalized = $this->codes->normalize($phone);

        if ($normalized === null) {
            throw new PatientLoginRefused('phone_invalid', 422);
        }

        $key = 'patient-password:'.$normalized.'|'.(string) $ip;

        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            throw new PatientLoginRefused('too_many_attempts', 429, RateLimiter::availableIn($key));
        }

        $user = User::query()->where('phone', $normalized)->first();

        if ($user === null || $user->password === null || $user->password === '') {
            // Spend the work a real check would spend, then answer like a wrong password.
            Hash::make($password);
            RateLimiter::hit($key, self::DECAY_SECONDS);

            throw new PatientLoginRefused('credentials_invalid', 422);
        }

        if (Hash::check($password, (string) $user->password) === false) {
            RateLimiter::hit($key, self::DECAY_SECONDS);

            throw new PatientLoginRefused('credentials_invalid', 422);
        }

        if ($user->account_status !== 'active') {
            throw new PatientLoginRefused('account_inactive', 403);
        }

        if ($this->codes->mayUsePatientDoorForUser((string) $user->id) === false) {
            throw new PatientLoginRefused('staff_account', 403);
        }

        RateLimiter::clear($key);

        $user->forceFill(['last_authenticated_at' => now()])->save();

        return $user;
    }
}
