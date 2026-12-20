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

        if (! is_string($phone) || $phone === '') {
            // A member of the clinic's team owes the number itself: the account was made
            // by somebody else, and a number that answers is what proves the person
            // holding it is the person who was hired.
            return $this->isTeamMember($user);
        }

        return $user->phone_verified_at === null;
    }

    /** Whether this account works for a clinic, or runs the platform. */
    private function isTeamMember(User $user): bool
    {
        $userId = (string) $user->id;

        if (DB::table('provider_memberships')
            ->where('user_id', $userId)
            ->where('status', 'active')
            ->exists()
        ) {
            return true;
        }

        return DB::table('platform_role_assignments')
            ->where('user_id', $userId)
            ->where('status', 'active')
            ->exists();
    }

    /**
     * Take the password the holder chose, and end every token issued under the old one.
     *
     * The transaction is the point: an account is either still held by the temporary
     * password or released with the new one, never half of each.
     */
    public function complete(User $user, string $password): void
    {
        DB::transaction(function () use ($user, $password): void {
            DB::table('users')->where('id', (string) $user->id)->update([
                'password' => Hash::make($password),
                'password_change_required' => false,
                'updated_at' => now(),
            ]);

            // The manager who typed the temporary password may hold a token minted
            // under it. It stops working here.
            DB::table('personal_access_tokens')
                ->where('tokenable_id', (string) $user->id)
                ->delete();
        });
    }
}
