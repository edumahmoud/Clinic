<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * The first sign-in of an account somebody else created.
 *
 * Two steps, in the server's order: the number on the account answers a code, and the
 * password the manager typed is replaced by one only the holder knows. Until both are
 * done every other route answers with the step still owed, so a client that skips one
 * is sent back to it.
 */
final class AccountOnboardingApiTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    private const TEMPORARY = 'Temporary!Passw0rd';

    protected function setUp(): void
    {
        parent::setUp();

        // The door answers success only when the code went: a provider that takes it.
        $this->acceptProviderMessages();
    }

    private const CHOSEN = 'MyOwn!Passw0rd2026';

    /** A number the demo deployment is allowed to answer with its code. */
    private const PHONE = '+201001234567';

    /**
     * @return array{0: User, 1: string} the account and a token from its temporary password
     */
    private function heldAccount(?string $phone = self::PHONE): array
    {
        $email = 'held.'.strtolower((string) bin2hex(random_bytes(4))).'@clinic.test';

        $user = User::query()->create([
            'name' => 'New Member',
            'email' => $email,
            'phone' => $phone,
            'password' => Hash::make(self::TEMPORARY),
            'account_status' => 'active',
        ]);

        DB::table('users')->where('id', (string) $user->id)->update(['password_change_required' => true]);

        $token = (string) $this->postJson('/api/v1/auth/token', [
            'email' => $email,
            'password' => self::TEMPORARY,
        ])->assertOk()->json('token');

        return [$user->refresh(), $token];
    }

    public function test_a_held_account_is_told_which_step_it_owes_and_nothing_else_opens(): void
    {
        [, $token] = $this->heldAccount();

        $this->withToken($token)
            ->getJson('/api/v1/me/memberships')
            ->assertForbidden()
            ->assertJsonPath('reason', 'phone_unverified')
            ->assertJsonPath('next', 'phone');
    }

    public function test_the_sign_in_answer_names_the_step_the_account_owes(): void
    {
        $this->heldAccount();

        $response = $this->postJson('/api/v1/auth/token', [
            'email' => (string) DB::table('users')->where('phone', self::PHONE)->value('email'),
            'password' => self::TEMPORARY,
        ])->assertOk();

        $this->assertSame('phone', $response->json('next'));

        // The token it hands back is the flow's token, not a working one.
        $abilities = PersonalAccessToken::findToken((string) $response->json('token'))?->abilities;

        $this->assertSame(['onboarding'], $abilities);
    }

    public function test_the_password_step_refuses_a_number_that_has_not_answered(): void
    {
        [, $token] = $this->heldAccount();

        $this->withToken($token)
            ->postJson('/api/v1/auth/onboarding/password', [
                'password' => self::CHOSEN,
                'password_confirmation' => self::CHOSEN,
            ])
            ->assertForbidden()
            ->assertJsonPath('reason', 'phone_unverified')
            ->assertJsonPath('next', 'phone');
    }

    public function test_the_code_then_the_password_releases_the_account(): void
    {
        [$user] = $this->heldAccount();

        $code = (string) $this->postJson('/api/v1/auth/onboarding/code', ['phone' => self::PHONE])
            ->assertOk()
            ->assertJsonPath('next', 'code')
            ->json('demo_code');

        $this->assertMatchesRegularExpression('/^[0-9]{6}$/', $code);

        $verified = $this->postJson('/api/v1/auth/onboarding/verify', [
            'phone' => self::PHONE,
            'code' => $code,
        ])->assertOk()->assertJsonPath('next', 'password');

        $onboardingToken = (string) $verified->json('token');

        $released = $this->withToken($onboardingToken)
            ->postJson('/api/v1/auth/onboarding/password', [
                'password' => self::CHOSEN,
                'password_confirmation' => self::CHOSEN,
            ])
            ->assertOk()
            ->assertJsonPath('next', null)
            ->assertJsonPath('user.password_change_required', false)
            ->assertJsonPath('user.phone_verified', true);

        $fresh = User::query()->findOrFail((string) $user->id);

        $this->assertFalse((bool) $fresh->password_change_required);
        $this->assertNotNull($fresh->phone_verified_at);
        $this->assertTrue(Hash::check(self::CHOSEN, (string) $fresh->password));

        // The released token works, and the account is a member's again.
        $this->withToken((string) $released->json('token'))
            ->getJson('/api/v1/me/memberships')
            ->assertOk();
    }

    public function test_a_wrong_code_leaves_the_account_held(): void
    {
        [$user] = $this->heldAccount();

        $this->postJson('/api/v1/auth/onboarding/code', ['phone' => self::PHONE])->assertOk();

        $this->postJson('/api/v1/auth/onboarding/verify', [
            'phone' => self::PHONE,
            'code' => '000000',
        ])->assertStatus(422)->assertJsonPath('errors.code.0', 'code_invalid');

        $fresh = User::query()->findOrFail((string) $user->id);

        $this->assertNull($fresh->phone_verified_at);
        $this->assertTrue((bool) $fresh->password_change_required);
    }

    public function test_an_account_with_no_number_owes_only_the_password(): void
    {
        [, $token] = $this->heldAccount(null);

        $this->withToken($token)
            ->postJson('/api/v1/auth/onboarding/password', [
                'password' => self::CHOSEN,
                'password_confirmation' => self::CHOSEN,
            ])
            ->assertOk()
            ->assertJsonPath('user.password_change_required', false);
    }

    public function test_a_number_with_no_account_is_told_no_code_was_sent(): void
    {
        // Nothing is sent for a number no account holds, and the door says so in the
        // status: a client that read only the status would otherwise wait for a code.
        $this->postJson('/api/v1/auth/onboarding/code', ['phone' => '+201555000111'])
            ->assertStatus(502)
            ->assertJsonPath('sent', false)
            ->assertJsonPath('error', 'code_not_sent')
            ->assertJsonMissingPath('demo_code');

        $this->assertSame(
            0,
            DB::table('patient_login_codes')->where('phone', '+201555000111')->count(),
        );
    }

    public function test_a_member_hired_with_a_number_is_created_unverified(): void
    {
        $provider = $this->makeProvider();
        $supervisor = User::query()->findOrFail($this->supervisorFor($provider));
        $this->withToken((string) $supervisor->createToken('onboarding-test')->plainTextToken);

        $this->postJson('/api/v1/providers/'.$provider.'/members', [
            'name' => 'Reception Two',
            'email' => 'reception.two@clinic.test',
            'password' => self::TEMPORARY,
            'phone' => '+201112223344',
            'role' => 'booking_employee',
        ])->assertCreated();

        $row = DB::table('users')->where('email', 'reception.two@clinic.test')->first();

        $this->assertNotNull($row);
        $this->assertSame('+201112223344', $row->phone);
        $this->assertNull($row->phone_verified_at);
    }

    public function test_a_code_the_provider_refused_is_a_502_here_too(): void
    {
        [$user] = $this->heldAccount();

        // A client of this test's own: the accepting provider setUp registered answers
        // first and would take the message this test needs refused.
        Http::swap(new Factory);

        Http::fake([
            '*/v1/otp/deliver' => Http::response(['error' => ['code' => 'SOMETHING_NEW']], 500),
        ]);

        config(['services.authevo.key' => 'test-key']);

        $this->postJson('/api/v1/auth/onboarding/code', ['phone' => (string) $user->phone])
            ->assertStatus(502)
            ->assertJsonPath('sent', false)
            ->assertJsonPath('error', 'code_not_sent')
            ->assertJsonPath('reason', 'provider_refused');
    }

    public function test_a_held_account_with_no_number_types_one_and_the_code_goes_to_it(): void
    {
        [$user, $token] = $this->heldAccount(null);

        $this->withToken($token)
            ->postJson('/api/v1/auth/onboarding/phone', ['phone' => '+201000000001'])
            ->assertOk()
            ->assertJsonPath('phone', '+201000000001')
            ->assertJsonPath('next', 'phone');

        $this->assertSame('+201000000001', (string) DB::table('users')->where('id', (string) $user->id)->value('phone'));

        $code = (string) $this->postJson('/api/v1/auth/onboarding/code', ['phone' => '+201000000001'])
            ->assertOk()
            ->assertJsonPath('next', 'code')
            ->json('demo_code');

        $this->assertMatchesRegularExpression('/^[0-9]{6}$/', $code);

        $verified = $this->postJson('/api/v1/auth/onboarding/verify', [
            'phone' => '+201000000001',
            'code' => $code,
        ])->assertOk()->assertJsonPath('next', 'password');

        $this->withToken((string) $verified->json('token'))
            ->postJson('/api/v1/auth/onboarding/password', [
                'password' => self::CHOSEN,
                'password_confirmation' => self::CHOSEN,
            ])
            ->assertOk()
            ->assertJsonPath('user.phone', '+201000000001')
            ->assertJsonPath('user.password_change_required', false);
    }

    public function test_the_number_step_refuses_a_number_another_account_holds(): void
    {
        [, $token] = $this->heldAccount(null);
        $this->heldAccount('+201000000002');

        $this->withToken($token)
            ->postJson('/api/v1/auth/onboarding/phone', ['phone' => '+201000000002'])
            ->assertStatus(422)
            ->assertJsonPath('errors.phone.0', 'phone_taken');

        $this->assertNull(
            DB::table('users')->where('email', 'like', 'held.%')->where('phone', '+201000000002')->value('phone_verified_at'),
        );
    }

    public function test_retyping_the_number_already_proved_keeps_the_proof(): void
    {
        [$user, $token] = $this->heldAccount();

        DB::table('users')->where('id', (string) $user->id)->update(['phone_verified_at' => now()]);
        $this->app['auth']->forgetGuards();

        $this->withToken($token)
            ->postJson('/api/v1/auth/onboarding/phone', ['phone' => self::PHONE])
            ->assertOk();

        $this->assertNotNull(DB::table('users')->where('id', (string) $user->id)->value('phone_verified_at'));

        // The proof still stands, so the password step no longer sends it back.
        $this->withToken($token)
            ->postJson('/api/v1/auth/onboarding/password', [
                'password' => self::CHOSEN,
                'password_confirmation' => self::CHOSEN,
            ])
            ->assertOk();
    }

    public function test_the_password_step_saves_the_address_the_holder_typed(): void
    {
        [$user, $token] = $this->heldAccount();

        DB::table('users')->where('id', (string) $user->id)->update(['phone_verified_at' => now()]);
        $this->app['auth']->forgetGuards();

        $this->withToken($token)
            ->postJson('/api/v1/auth/onboarding/password', [
                'email' => 'My.Own@Clinic.Test',
                'password' => self::CHOSEN,
                'password_confirmation' => self::CHOSEN,
            ])
            ->assertOk()
            ->assertJsonPath('user.email', 'my.own@clinic.test');

        $this->assertSame(
            'my.own@clinic.test',
            (string) DB::table('users')->where('id', (string) $user->id)->value('email'),
        );
    }

    public function test_the_password_step_refuses_an_address_another_account_holds(): void
    {
        [$user, $token] = $this->heldAccount();

        DB::table('users')->where('id', (string) $user->id)->update(['phone_verified_at' => now()]);
        $this->app['auth']->forgetGuards();

        $taken = (string) DB::table('users')->where('id', '<>', (string) $user->id)->value('email');

        $this->withToken($token)
            ->postJson('/api/v1/auth/onboarding/password', [
                'email' => $taken,
                'password' => self::CHOSEN,
                'password_confirmation' => self::CHOSEN,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('email');

        // Nothing was written: the account is still held and still on its old address.
        $row = DB::table('users')->where('id', (string) $user->id)->first();

        $this->assertTrue((bool) $row->password_change_required);
        $this->assertNotSame($taken, (string) $row->email);
    }

    /** The supervisor whose token may hire a member. */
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
}
