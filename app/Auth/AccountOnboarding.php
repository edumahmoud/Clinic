<?php

declare(strict_types=1);

namespace App\Auth;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * The first sign-in of an account somebody else created.
 *
 * A clinic manager types the first password of every member they hire, and the platform
 * makes its first administrator the same way. Until the holder has done two things -
 * proved the number on the account, and chosen a password of their own - the account is
 * held on this flow. The holding is not a screen's decision: `EnsurePasswordIsFresh`
 * answers every other route with the step that is still owed, so a client that skips a
 * step is sent back to it rather than let through.
 *
 * An account with no number on it owes only the password: there is nothing to prove, and
 * the flow says so instead of stranding the account on a code that cannot be sent.
 */
final class AccountOnboarding
{
    /** The number on the account has not answered yet. */
    public const PHONE = 'phone';

    /** The code has gone out; the next screen asks for it. */
    public const CODE = 'code';

    /** The number answered; the password somebody else typed is what is left. */
    public const PASSWORD = 'password';

    /** The step this account still owes, or null when it owes none. */
    public function nextStep(User $user): ?string
    {
        if (! (bool) $user->password_change_required) {
            return null;
        }

        return $this->owesPhone($user) ? self::PHONE : self::PASSWORD;
    }

    /**
     * Whether the account carries a number that has never proved itself.
     *
     * A member hired without a number owes nothing here: the code is the one step this
     * flow cannot invent, and asking for it would hold an account that has no way out.
     */
    public function owesPhone(User $user): bool
    {
        $phone = $user->phone;

        return is_string($phone) && $phone !== '' && $user->phone_verified_at === null;
    }

    /**
     * Take the password the holder chose, and end every token issued under the old one.
     *
     * The transaction is the point: an account is either still held by the temporary
     * password or released with the new one, never half of each. An address the holder
     * typed themselves is written in the same step, because the one the clinic made the
     * account with may be a placeholder nobody reads.
     */
    public function complete(User $user, string $password, ?string $email = null): void
    {
        DB::transaction(function () use ($user, $password, $email): void {
            $changes = [
                'password' => Hash::make($password),
                'password_change_required' => false,
                'updated_at' => now(),
            ];

            if ($email !== null) {
                $changes['email'] = $email;
            }

            DB::table('users')->where('id', (string) $user->id)->update($changes);

            // The manager who typed the temporary password may hold a token minted
            // under it. It stops working here.
            DB::table('personal_access_tokens')
                ->where('tokenable_id', (string) $user->id)
                ->delete();
        });
    }
}
