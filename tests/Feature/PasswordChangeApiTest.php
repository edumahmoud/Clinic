<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * The password a clinic manager chose is temporary, and the account knows it.
 *
 * Until the member replaces it, every authenticated route except the one that replaces
 * it answers 403 with a reason the client can act on: the manager who typed the password
 * must not keep a working way into somebody else's account.
 */
final class PasswordChangeApiTest extends TestCase
{
    use RefreshDatabase;

    private const TEMPORARY = 'Temporary!Passw0rd';

    private const CHOSEN = 'MyOwn!Passw0rd2026';

    /**
     * @return array{0: string, 1: string}
     */
    private function accountWithTemporaryPassword(): array
    {
        $email = 'temp.'.Str::lower(Str::random(8)).'@clinic.test';

        $user = User::query()->create([
            'name' => 'Temp Member',
            'email' => $email,
            'password' => Hash::make(self::TEMPORARY),
            'account_status' => 'active',
        ]);

        DB::table('users')->where('id', (string) $user->id)->update(['password_change_required' => true]);

        return [$email, (string) $user->id];
    }

    private function tokenFor(string $email, string $password): string
    {
        return (string) $this->postJson('/api/v1/auth/token', ['email' => $email, 'password' => $password])
            ->assertOk()
            ->json('token');
    }

    public function test_a_temporary_password_holds_the_account_until_it_is_replaced(): void
    {
        [$email, $id] = $this->accountWithTemporaryPassword();

        $token = $this->tokenFor($email, self::TEMPORARY);

        $this->withToken($token)
            ->getJson('/api/v1/me/memberships')
            ->assertForbidden()
            ->assertJsonPath('reason', 'password_change_required');

        // The account can still describe itself, so a client knows why it is held.
        $this->withToken($token)
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('user.password_change_required', true);

        // A wrong current password changes nothing.
        $this->withToken($token)
            ->postJson('/api/v1/auth/password', [
                'current_password' => 'not-the-one',
                'password' => self::CHOSEN,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('current_password');

        $this->withToken($token)
            ->postJson('/api/v1/auth/password', [
                'current_password' => self::TEMPORARY,
                'password' => self::CHOSEN,
            ])
            ->assertOk()
            ->assertJsonPath('status', 'password_changed');

        // The same session works now, and the flag is gone.
        $this->withToken($token)->getJson('/api/v1/me/memberships')->assertOk();

        $user = User::query()->findOrFail($id);

        $this->assertFalse((bool) $user->password_change_required);
        $this->assertTrue(Hash::check(self::CHOSEN, (string) $user->password));

        // The temporary password no longer signs in; the chosen one does.
        $this->postJson('/api/v1/auth/token', ['email' => $email, 'password' => self::TEMPORARY])
            ->assertStatus(422);

        $this->postJson('/api/v1/auth/token', ['email' => $email, 'password' => self::CHOSEN])
            ->assertOk();
    }

    public function test_a_normal_account_is_not_held(): void
    {
        $email = 'patient.'.Str::lower(Str::random(8)).'@clinic.test';

        User::query()->create([
            'name' => 'Ordinary Patient',
            'email' => $email,
            'password' => Hash::make(self::CHOSEN),
            'account_status' => 'active',
        ]);

        $token = $this->tokenFor($email, self::CHOSEN);

        $this->withToken($token)->getJson('/api/v1/me/memberships')->assertOk();
    }

    public function test_the_new_password_must_be_long_enough_and_different(): void
    {
        [$email] = $this->accountWithTemporaryPassword();

        $token = $this->tokenFor($email, self::TEMPORARY);

        $this->withToken($token)
            ->postJson('/api/v1/auth/password', [
                'current_password' => self::TEMPORARY,
                'password' => 'short',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('password');

        $this->withToken($token)
            ->postJson('/api/v1/auth/password', [
                'current_password' => self::TEMPORARY,
                'password' => self::TEMPORARY,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('password');
    }

    public function test_replacing_the_password_ends_the_other_sessions(): void
    {
        [$email, $id] = $this->accountWithTemporaryPassword();

        // Two tokens issued under the same temporary password: the manager's and the member's.
        $first = $this->tokenFor($email, self::TEMPORARY);
        $second = $this->tokenFor($email, self::TEMPORARY);

        $this->withToken($first)
            ->postJson('/api/v1/auth/password', [
                'current_password' => self::TEMPORARY,
                'password' => self::CHOSEN,
            ])
            ->assertOk();

        $this->assertSame(1, DB::table('personal_access_tokens')->where('tokenable_id', $id)->count());

        $this->app['auth']->forgetGuards();

        // The other token was issued under a password that no longer exists.
        $this->withToken($second)->getJson('/api/v1/me/memberships')->assertUnauthorized();
    }
}
