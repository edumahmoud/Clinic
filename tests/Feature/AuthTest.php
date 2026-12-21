<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * Registration, sign-in and the tenant gate, exercised over HTTP against MySQL.
 * Tokens are the Flutter path; the session cookie is the SPA path; both come
 * from the same endpoints.
 */
final class AuthTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_registration_creates_an_active_user_and_returns_a_token(): void
    {
        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'New Patient',
            'email' => 'New.Patient@Example.test',
            'password' => 'correct-horse-battery',
        ]);

        $response->assertCreated();
        $response->assertJsonPath('user.email', 'new.patient@example.test');
        $response->assertJsonPath('user.account_status', 'active');
        $this->assertNotEmpty($response->json('token'));

        $user = User::query()->where('email', 'new.patient@example.test')->firstOrFail();
        $this->assertTrue(Hash::check('correct-horse-battery', (string) $user->password));
        $this->assertNotNull($user->last_authenticated_at);
    }

    public function test_registration_rejects_a_short_password(): void
    {
        $this->postJson('/api/v1/auth/register', [
            'name' => 'New Patient',
            'email' => 'short@example.test',
            'password' => 'short',
        ])->assertStatus(422)->assertJsonValidationErrors('password');
    }

    public function test_login_returns_a_token_and_records_the_sign_in_time(): void
    {
        $this->makeCredentials('doctor@example.test', 'correct-horse-battery');

        $response = $this->postJson('/api/v1/auth/login', [
            'email' => 'doctor@example.test',
            'password' => 'correct-horse-battery',
        ]);

        $response->assertOk();
        $this->assertNotEmpty($response->json('token'));

        $user = User::query()->where('email', 'doctor@example.test')->firstOrFail();
        $this->assertNotNull($user->last_authenticated_at);
    }

    public function test_login_rejects_wrong_credentials(): void
    {
        $this->makeCredentials('doctor@example.test', 'correct-horse-battery');

        $this->postJson('/api/v1/auth/login', [
            'email' => 'doctor@example.test',
            'password' => 'wrong-password-here',
        ])->assertStatus(422);
    }

    public function test_login_says_when_no_account_holds_the_address(): void
    {
        $this->postJson('/api/v1/auth/login', [
            'email' => 'nobody@example.test',
            'password' => 'correct-horse-battery',
        ])->assertStatus(422)->assertJsonPath('reason', 'account_not_found');
    }

    public function test_login_says_when_the_password_is_wrong(): void
    {
        $this->makeCredentials('doctor@example.test', 'correct-horse-battery');

        $this->postJson('/api/v1/auth/login', [
            'email' => 'doctor@example.test',
            'password' => 'wrong-password-here',
        ])->assertStatus(422)->assertJsonPath('reason', 'bad_password');
    }

    public function test_login_is_rate_limited_after_five_failures(): void
    {
        $this->makeCredentials('doctor@example.test', 'correct-horse-battery');

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->postJson('/api/v1/auth/login', [
                'email' => 'doctor@example.test',
                'password' => 'wrong-password-here',
            ])->assertStatus(422);
        }

        $this->postJson('/api/v1/auth/login', [
            'email' => 'doctor@example.test',
            'password' => 'correct-horse-battery',
        ])->assertStatus(429);
    }

    public function test_a_token_authenticates_the_me_endpoint(): void
    {
        $token = $this->tokenFor('me@example.test', 'correct-horse-battery');

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('user.email', 'me@example.test');
    }

    public function test_logout_removes_the_token_row(): void
    {
        $token = $this->tokenFor('leaving@example.test', 'correct-horse-battery');

        $this->assertSame(1, DB::table('personal_access_tokens')->count());

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/v1/auth/logout')
            ->assertOk()
            ->assertJsonPath('status', 'signed_out');

        // The revocation is asserted on the row itself: the test client keeps the
        // session cookie from the same request, so a follow-up call could be
        // authenticated by the session even after the token is gone.
        $this->assertSame(0, DB::table('personal_access_tokens')->count());
    }

    public function test_a_revoked_token_no_longer_authenticates(): void
    {
        $token = $this->tokenFor('revoked@example.test', 'correct-horse-battery');

        DB::table('personal_access_tokens')->delete();

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/v1/auth/me')
            ->assertStatus(401);
    }

    public function test_a_member_can_read_their_provider(): void
    {
        $provider = $this->makeProvider();
        $this->makeBranch($provider, 'MAIN');
        $userId = $this->makeUser();
        $this->makeMembership($provider, $userId);
        $token = $this->tokenForUser($userId);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/v1/providers/'.$provider)
            ->assertOk()
            ->assertJsonPath('provider.id', $provider)
            ->assertJsonPath('provider.branches', 1);
    }

    public function test_a_user_without_a_membership_gets_403(): void
    {
        $provider = $this->makeProvider();
        $token = $this->tokenForUser($this->makeUser());

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/v1/providers/'.$provider)
            ->assertStatus(403);
    }

    public function test_a_member_of_another_provider_gets_403(): void
    {
        $providerA = $this->makeProvider();
        $providerB = $this->makeProvider();
        $userId = $this->makeUser();
        $this->makeMembership($providerA, $userId);
        $token = $this->tokenForUser($userId);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/v1/providers/'.$providerB)
            ->assertStatus(403);
    }

    private function makeCredentials(string $email, string $password): void
    {
        DB::table('users')->insert([
            'id' => (string) Str::uuid(),
            'name' => 'Credential Holder',
            'email' => $email,
            'password' => Hash::make($password),
            'account_status' => 'active',
        ]);
    }

    private function tokenFor(string $email, string $password): string
    {
        $this->makeCredentials($email, $password);

        $response = $this->postJson('/api/v1/auth/token', [
            'email' => $email,
            'password' => $password,
        ]);

        return (string) $response->json('token');
    }

    private function tokenForUser(string $userId): string
    {
        $user = User::query()->findOrFail($userId);

        return $user->createToken('test')->plainTextToken;
    }
}
