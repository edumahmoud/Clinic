<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * A token has a life, and an account that stops being active ends it.
 *
 * The token is the credential the client holds, so the two things that must be true
 * are that it expires on its own after 30 days, and that suspending or closing the
 * account takes effect on the very next request rather than at that expiry.
 */
final class TokenLifecycleTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_an_issued_token_expires_after_thirty_days(): void
    {
        $this->assertSame(43200, (int) config('sanctum.expiration'));

        $userId = $this->makeUser();
        $user = User::query()->findOrFail($userId);

        $token = $user->createToken('api');

        $expiresAt = DB::table('personal_access_tokens')->where('id', $token->accessToken->id)->value('expires_at');

        $this->assertNotNull($expiresAt);
        $this->assertTrue(
            Carbon::parse((string) $expiresAt)->between(now()->addDays(29), now()->addDays(31)),
            'expires_at was '.$expiresAt
        );
    }

    public function test_a_suspended_account_stops_working_on_the_next_request_and_loses_its_tokens(): void
    {
        $userId = $this->makeUser();
        $this->authenticate($userId);

        $this->getJson('/api/v1/auth/me')->assertOk();

        DB::table('users')->where('id', $userId)->update(['account_status' => 'suspended']);

        // The request guard caches the user it resolved; a real request is a new
        // process, so the test forgets the guards to see what a client would see.
        $this->app['auth']->forgetGuards();

        $this->getJson('/api/v1/auth/me')
            ->assertUnauthorized()
            ->assertJsonPath('reason', 'account_not_active');

        $this->assertSame(0, DB::table('personal_access_tokens')->where('tokenable_id', $userId)->count());
    }

    public function test_a_closed_account_loses_its_tokens_the_moment_the_row_changes(): void
    {
        $userId = $this->makeUser();
        $user = User::query()->findOrFail($userId);
        $user->createToken('api');
        $this->assertSame(1, DB::table('personal_access_tokens')->where('tokenable_id', $userId)->count());

        // The model path: any code that saves the new status drops the tokens itself.
        $user->forceFill(['account_status' => 'closed'])->save();

        $this->assertSame(0, DB::table('personal_access_tokens')->where('tokenable_id', $userId)->count());
    }

    public function test_one_suspended_account_does_not_touch_another_accounts_token(): void
    {
        $suspended = $this->makeUser();
        $other = $this->makeUser();
        $this->authenticate($suspended);
        $this->authenticate($other);

        DB::table('users')->where('id', $suspended)->update(['account_status' => 'suspended']);

        $this->app['auth']->forgetGuards();
        $this->authenticate($suspended);
        $this->getJson('/api/v1/auth/me')->assertUnauthorized();

        $this->assertSame(0, DB::table('personal_access_tokens')->where('tokenable_id', $suspended)->count());
        $this->assertSame(1, DB::table('personal_access_tokens')->where('tokenable_id', $other)->count());
    }

    public function test_signing_out_deletes_only_that_token(): void
    {
        $userId = $this->makeUser();
        $user = User::query()->findOrFail($userId);
        $user->createToken('other device');
        $this->authenticate($userId);

        $this->postJson('/api/v1/auth/logout')->assertOk();

        $this->assertSame(1, DB::table('personal_access_tokens')->where('tokenable_id', $userId)->count());
    }

    private function authenticate(string $userId): void
    {
        $user = User::query()->findOrFail($userId);

        $this->app['auth']->forgetGuards();

        $this->withToken((string) $user->createToken('token-lifecycle-test')->plainTextToken);
    }
}
