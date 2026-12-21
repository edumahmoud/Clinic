<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * The number on a signed-in account proves itself before it is kept.
 *
 * What is checked: a code goes to the number the account asks for, the number is not
 * written until the code comes back, a wrong code leaves the account exactly as it was, the
 * right one stores the number and marks it verified, and a number another account already
 * holds is refused before any message is spent.
 */
final class AccountPhoneTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    private const PHONE = '+201001234567';

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();
        config([
            'services.authevo.key' => 'test-key',
            'deliveries.lazy_flush' => false,
            'patient_login.demo' => true,
            'patient_login.demo_phones' => self::PHONE,
        ]);
    }

    public function test_the_number_is_stored_only_after_the_code_comes_back(): void
    {
        $user = $this->makeUnverifiedUser();
        $this->authenticate($user);

        $sent = $this->postJson('/api/v1/auth/me/phone/code', ['phone' => self::PHONE])
            ->assertOk()
            ->assertJsonPath('sent', true);

        // Nothing about the account has changed yet: the number is on the code row.
        $this->assertNull(User::query()->findOrFail($user)->phone);
        $this->assertNull(User::query()->findOrFail($user)->phone_verified_at);

        $this->postJson('/api/v1/auth/me/phone/verify', [
            'phone' => self::PHONE,
            'code' => (string) $sent->json('demo_code'),
        ])->assertOk()->assertJsonPath('verified', true);

        $fresh = User::query()->findOrFail($user);

        $this->assertSame(self::PHONE, $fresh->phone);
        $this->assertNotNull($fresh->phone_verified_at);
    }

    public function test_a_wrong_code_leaves_the_account_alone(): void
    {
        $user = $this->makeUnverifiedUser();
        $this->authenticate($user);

        $this->postJson('/api/v1/auth/me/phone/code', ['phone' => self::PHONE])->assertOk();

        $this->postJson('/api/v1/auth/me/phone/verify', ['phone' => self::PHONE, 'code' => '000000'])
            ->assertStatus(422)
            ->assertJsonPath('verified', false);

        $fresh = User::query()->findOrFail($user);

        $this->assertNull($fresh->phone);
        $this->assertNull($fresh->phone_verified_at);
    }

    public function test_a_number_another_account_holds_is_refused_before_a_message_is_spent(): void
    {
        $this->makeRegisteredPatient(self::PHONE);

        $user = $this->makeUnverifiedUser();
        $this->authenticate($user);

        $this->postJson('/api/v1/auth/me/phone/code', ['phone' => self::PHONE])
            ->assertStatus(422)
            ->assertJsonValidationErrors('phone');

        Http::assertNothingSent();
        $this->assertSame(0, DB::table('patient_login_codes')->where('phone', self::PHONE)->count());
    }

    public function test_the_account_reads_back_what_it_holds(): void
    {
        $user = $this->makeUnverifiedUser();
        $this->authenticate($user);

        $this->getJson('/api/v1/auth/me/phone')
            ->assertOk()
            ->assertJsonPath('phone', null)
            ->assertJsonPath('verified', false);
    }

    /**
     * An account with no number on it and nothing proved: the fixture account arrives
     * verified, and this test is about the road to that state.
     */
    private function makeUnverifiedUser(): string
    {
        $userId = $this->makeUser();

        DB::table('users')->where('id', $userId)->update([
            'phone' => null,
            'phone_verified_at' => null,
        ]);

        return $userId;
    }

    private function authenticate(string $userId): void
    {
        $user = User::query()->findOrFail($userId);

        $this->app['auth']->forgetGuards();

        $this->withToken((string) $user->createToken('account-phone-test')->plainTextToken);
    }
}
