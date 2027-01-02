<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * The phones an account's notifications can reach.
 *
 * The rules under test: a signed-in account registers a token for itself and nobody
 * else, the same token signing in again as somebody else moves to them - a shared
 * phone belongs to whoever is on it now - and leaving takes the token off the API
 * without touching anybody else's.
 */
final class DeviceTokenApiTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_a_signed_in_account_registers_its_phone(): void
    {
        $user = $this->makeUser();
        $this->authenticate($user);

        $this->postJson('/api/v1/me/device-tokens', [
            'token' => 'fcm-token-one',
            'platform' => 'android',
        ])->assertCreated()->assertJson(['registered' => true]);

        $row = DB::table('device_tokens')->where('token', 'fcm-token-one')->first();

        $this->assertNotNull($row);
        $this->assertSame($user, (string) $row->user_id);
        $this->assertSame('android', (string) $row->platform);
    }

    public function test_registering_twice_keeps_one_row(): void
    {
        $user = $this->makeUser();
        $this->authenticate($user);

        $this->postJson('/api/v1/me/device-tokens', ['token' => 'fcm-token-one'])->assertCreated();
        $this->postJson('/api/v1/me/device-tokens', ['token' => 'fcm-token-one'])->assertCreated();

        $this->assertSame(1, DB::table('device_tokens')->where('token', 'fcm-token-one')->count());
    }

    public function test_a_new_token_retires_the_account_s_older_ones(): void
    {
        $user = $this->makeUser();
        $other = $this->makeUser();

        $this->authenticate($other);
        $this->postJson('/api/v1/me/device-tokens', ['token' => 'somebody-elses-phone'])->assertCreated();

        $this->authenticate($user);
        $this->postJson('/api/v1/me/device-tokens', ['token' => 'before-the-reinstall'])->assertCreated();
        $this->postJson('/api/v1/me/device-tokens', ['token' => 'after-the-reinstall'])->assertCreated();

        // One phone, one token. A reinstalled app or a rotated token leaves its
        // predecessor behind, and the sender reaches every row the account holds - so
        // the same message arrived twice on the same phone.
        $this->assertSame(0, DB::table('device_tokens')->where('token', 'before-the-reinstall')->count());
        $this->assertSame(1, DB::table('device_tokens')->where('token', 'after-the-reinstall')->count());
        $this->assertSame($user, (string) DB::table('device_tokens')->where('token', 'after-the-reinstall')->value('user_id'));

        // Another account's phone is not this account's to retire.
        $this->assertSame(1, DB::table('device_tokens')->where('token', 'somebody-elses-phone')->count());
    }

    public function test_a_token_that_signs_in_as_somebody_else_moves_to_them(): void
    {
        $first = $this->makeUser();
        $second = $this->makeUser();

        $this->authenticate($first);
        $this->postJson('/api/v1/me/device-tokens', ['token' => 'shared-phone'])->assertCreated();

        $this->authenticate($second);
        $this->postJson('/api/v1/me/device-tokens', ['token' => 'shared-phone'])->assertCreated();

        // One row, and it belongs to the account that is on the phone now: the
        // first patient's visits must not be pushed to the second patient's phone.
        $rows = DB::table('device_tokens')->where('token', 'shared-phone')->get();

        $this->assertCount(1, $rows);
        $this->assertSame($second, (string) $rows->first()->user_id);
    }

    public function test_signing_out_takes_the_phone_off_the_api(): void
    {
        $user = $this->makeUser();
        $this->authenticate($user);

        $this->postJson('/api/v1/me/device-tokens', ['token' => 'fcm-token-one'])->assertCreated();

        $this->deleteJson('/api/v1/me/device-tokens', ['token' => 'fcm-token-one'])
            ->assertOk()
            ->assertJson(['registered' => false]);

        $this->assertSame(0, DB::table('device_tokens')->where('user_id', $user)->count());
    }

    public function test_an_account_cannot_remove_another_account_s_phone(): void
    {
        $owner = $this->makeUser();
        $other = $this->makeUser();

        $this->authenticate($owner);
        $this->postJson('/api/v1/me/device-tokens', ['token' => 'owner-phone'])->assertCreated();

        $this->authenticate($other);
        $this->deleteJson('/api/v1/me/device-tokens', ['token' => 'owner-phone'])->assertOk();

        $this->assertSame(1, DB::table('device_tokens')->where('token', 'owner-phone')->count());
    }

    public function test_a_token_is_required(): void
    {
        $user = $this->makeUser();
        $this->authenticate($user);

        $this->postJson('/api/v1/me/device-tokens', ['token' => ''])->assertStatus(422);
    }

    public function test_registering_needs_a_signed_in_account(): void
    {
        $this->postJson('/api/v1/me/device-tokens', ['token' => 'fcm-token-one'])->assertUnauthorized();
    }

    private function authenticate(string $userId): void
    {
        $user = User::query()->findOrFail($userId);

        $this->app['auth']->forgetGuards();

        $this->withToken((string) $user->createToken('device-token-api-test')->plainTextToken);
    }
}
