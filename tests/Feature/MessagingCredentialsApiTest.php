<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * The key the centre's patient codes are sent with, and the screen that owns it.
 *
 * What is checked: the deployment's own key answers until the centre saves one, a saved
 * key is stored encrypted and never handed back, four characters and their source are
 * what a manager sees, saving the endpoint does not erase the secret, the test button
 * sends with a key that has not been saved yet and shows the provider's own refusal, and
 * nobody but the centre's manager can read or replace any of it.
 */
final class MessagingCredentialsApiTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    private const ENV_KEY = 'env-key-abcdef1234';

    private const TYPED_KEY = 'typed-key-9f8e7d6c5b4a';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.authevo.key' => self::ENV_KEY,
            'services.authevo.base_url' => 'https://api.authevo.dev',
            'services.authevo.language' => 'ar',
        ]);
    }

    public function test_the_deployment_key_answers_until_the_centre_saves_one(): void
    {
        $provider = $this->makeProvider();
        $this->authenticate($this->supervisorFor($provider));

        $this->getJson('/api/v1/providers/'.$provider.'/messaging')
            ->assertOk()
            ->assertJsonPath('source', 'environment')
            ->assertJsonPath('key_set', true)
            ->assertJsonPath('key_last4', '1234')
            ->assertJsonPath('language', 'ar')
            ->assertJsonPath('base_url', 'https://api.authevo.dev');
    }

    public function test_a_saved_key_is_stored_encrypted_and_never_comes_back(): void
    {
        $provider = $this->makeProvider();
        $this->authenticate($this->supervisorFor($provider));

        $answer = $this->putJson('/api/v1/providers/'.$provider.'/messaging', [
            'api_key' => self::TYPED_KEY,
            'base_url' => 'https://api.authevo.dev',
            'language' => 'en',
        ])->assertOk();

        $answer->assertJsonPath('source', 'database')
            ->assertJsonPath('key_set', true)
            ->assertJsonPath('key_last4', substr(self::TYPED_KEY, -4))
            ->assertJsonPath('language', 'en');

        // The secret itself is nowhere in what the screen is told.
        $this->assertStringNotContainsString(self::TYPED_KEY, $answer->getContent());

        $stored = (string) DB::table('provider_messaging_credentials')->where('provider_id', $provider)->value('api_key_ciphertext');

        $this->assertNotSame(self::TYPED_KEY, $stored);
        $this->assertSame(self::TYPED_KEY, Crypt::decryptString($stored));

        // And the read that follows says the same thing.
        $this->getJson('/api/v1/providers/'.$provider.'/messaging')
            ->assertOk()
            ->assertJsonPath('source', 'database')
            ->assertJsonPath('key_last4', substr(self::TYPED_KEY, -4));
    }

    public function test_saving_the_endpoint_keeps_the_key_that_is_already_stored(): void
    {
        $provider = $this->makeProvider();
        $this->authenticate($this->supervisorFor($provider));

        $this->putJson('/api/v1/providers/'.$provider.'/messaging', ['api_key' => self::TYPED_KEY])->assertOk();

        // An empty box is "keep the key", not "erase it": a manager who corrects the
        // endpoint must not lose the secret beside it.
        $this->putJson('/api/v1/providers/'.$provider.'/messaging', [
            'api_key' => '',
            'base_url' => 'https://api.authevo.dev/v2',
        ])->assertOk()->assertJsonPath('key_last4', substr(self::TYPED_KEY, -4));

        $this->assertSame(
            self::TYPED_KEY,
            Crypt::decryptString((string) DB::table('provider_messaging_credentials')->where('provider_id', $provider)->value('api_key_ciphertext')),
        );
    }

    public function test_the_test_button_sends_with_a_key_that_was_not_saved_yet(): void
    {
        $provider = $this->makeProvider();
        $this->authenticate($this->supervisorFor($provider));

        Http::fake(['*' => Http::response(['data' => ['message_id' => 'msg-test-1']], 200)]);

        $this->postJson('/api/v1/providers/'.$provider.'/messaging/test', [
            'phone' => '+201150804903',
            'api_key' => self::TYPED_KEY,
        ])->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('status', 200);

        // Nothing was stored by testing: the key is tried, and only saving keeps it.
        $this->assertSame(0, DB::table('provider_messaging_credentials')->count());

        Http::assertSent(function (Request $request): bool {
            $body = $request->data();

            return $request->url() === 'https://api.authevo.dev/v1/otp/deliver'
                && $request->hasHeader('Authorization', 'Bearer '.self::TYPED_KEY)
                && ($body['phone'] ?? null) === '+201150804903'
                && ($body['code'] ?? null) === '000000';
        });
    }

    public function test_a_refusal_is_shown_as_the_provider_said_it(): void
    {
        $provider = $this->makeProvider();
        $this->authenticate($this->supervisorFor($provider));

        Http::fake(['*' => Http::response([
            'error' => ['code' => 'DEPOSIT_REQUIRED', 'message' => 'Account has no credit'],
        ], 402)]);

        $this->postJson('/api/v1/providers/'.$provider.'/messaging/test', [
            'phone' => '+201150804903',
        ])->assertOk()
            ->assertJsonPath('ok', false)
            ->assertJsonPath('status', 402)
            ->assertJsonPath('error_code', 'DEPOSIT_REQUIRED');

        // The refusal is on the trail, without the key that was used.
        $row = DB::table('provider_audit_log')->where('action', 'messaging.tested')->first();

        $this->assertNotNull($row);
        $this->assertStringNotContainsString(self::ENV_KEY, (string) $row->after_state);
        $this->assertStringContainsString('DEPOSIT_REQUIRED', (string) $row->after_state);
    }

    public function test_a_test_with_no_key_at_all_says_so_instead_of_calling_the_provider(): void
    {
        $provider = $this->makeProvider();
        $this->authenticate($this->supervisorFor($provider));

        config(['services.authevo.key' => '']);
        Http::fake();

        $this->postJson('/api/v1/providers/'.$provider.'/messaging/test', [
            'phone' => '+201150804903',
        ])->assertOk()
            ->assertJsonPath('ok', false)
            ->assertJsonPath('error_code', 'no_key');

        Http::assertNothingSent();
    }

    public function test_only_the_centre_manager_reads_or_replaces_the_key(): void
    {
        $provider = $this->makeProvider();

        // A member of the centre with the clinical grant: the key is not theirs.
        $member = $this->makeUser();
        $membership = $this->makeMembership($provider, $member);
        $this->makeCapabilityGrant($provider, $membership, 'clinical');
        $this->authenticate($member);

        $this->getJson('/api/v1/providers/'.$provider.'/messaging')->assertForbidden();
        $this->putJson('/api/v1/providers/'.$provider.'/messaging', ['api_key' => self::TYPED_KEY])->assertForbidden();
        $this->postJson('/api/v1/providers/'.$provider.'/messaging/test', ['phone' => '+201150804903'])->assertForbidden();

        $this->assertSame(0, DB::table('provider_messaging_credentials')->count());
    }

    private function supervisorFor(string $providerId): string
    {
        $userId = $this->makeUser();
        $membershipId = $this->makeMembership($providerId, $userId);

        DB::table('provider_role_assignments')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $providerId,
            'membership_id' => $membershipId,
            'role' => 'provider_supervisor',
            'status' => 'active',
            'starts_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $userId;
    }

    private function authenticate(string $userId): void
    {
        $user = User::query()->findOrFail($userId);

        $this->app['auth']->forgetGuards();

        $this->withToken((string) $user->createToken('messaging-test')->plainTextToken);
    }
}
