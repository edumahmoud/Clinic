<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * A patient creates their own account from the mobile app: a name, a mobile number
 * and a password.
 *
 * The account it writes is a patient account and nothing else - no clinic membership,
 * no platform grant - and the token it is handed carries the `patient` ability, so the
 * same account that registered itself cannot open a clinic screen. The number is stored
 * unverified; the password proves the account, the code proves the number.
 */
final class PatientRegistrationApiTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    /**
     * @param  array<string, string>  $overrides
     */
    private function register(array $overrides = []): TestResponse
    {
        return $this->postJson('/api/v1/auth/patient/register', array_merge([
            'name' => 'منى فؤاد',
            'phone' => '0100 123 4567',
            'password' => 'Patient!Passw0rd2026',
        ], $overrides));
    }

<<<<<<< ours
    public function test_a_patient_registers_with_a_name_a_number_and_a_password(): void
    {
        $response = $this->register();

        $response->assertCreated()
            ->assertJsonPath('user.name', 'منى فؤاد')
            ->assertJsonPath('user.phone', '+201001234567')
            ->assertJsonStructure([
                'token',
                'user' => ['id', 'name', 'phone', 'password_change_required'],
                'patient' => ['id', 'display_name'],
            ]);

        $user = User::query()->where('phone', '+201001234567')->firstOrFail();

        $this->assertSame('active', $user->account_status);
        $this->assertNull($user->phone_verified_at);
        $this->assertNotSame('Patient!Passw0rd2026', $user->password);
        $this->assertTrue(Hash::check('Patient!Passw0rd2026', (string) $user->password));

        // The record the app reads is written with the account, in the same transaction.
        $patient = DB::table('patients')->where('user_id', (string) $user->id)->first();

        $this->assertNotNull($patient);
        $this->assertSame('منى فؤاد', (string) $patient->display_name);
        $this->assertSame('+201001234567', (string) $patient->phone);
    }

    public function test_the_token_is_a_patient_token_and_reaches_no_clinic_screen(): void
    {
        $token = (string) $this->register()->json('token');

        $row = PersonalAccessToken::findToken($token);

        $this->assertNotNull($row);
        $this->assertSame(['patient'], $row->abilities);

        $user = User::query()->where('phone', '+201001234567')->firstOrFail();

        $this->assertSame(0, DB::table('provider_memberships')->where('user_id', (string) $user->id)->count());
        $this->assertSame(0, DB::table('platform_role_assignments')->where('user_id', (string) $user->id)->count());

        $provider = $this->makeProvider();

        $this->withToken($token)
            ->getJson('/api/v1/providers/'.$provider.'/members')
            ->assertForbidden();
=======
    private function verify(string $phone, string $code): TestResponse
    {
        return $this->postJson('/api/v1/auth/patient/register/verify', [
            'phone' => $phone,
            'code' => $code,
        ]);
>>>>>>> theirs
    }

    public function test_registration_can_never_create_a_platform_administrator(): void
    {
        $this->register()->assertCreated();

        $this->assertSame(0, DB::table('platform_role_assignments')->count());
    }

    public function test_a_number_that_already_has_an_account_is_refused(): void
    {
        $this->register()->assertCreated();

        $this->register(['name' => 'شخص آخر'])
            ->assertStatus(422)
            ->assertJsonPath('reason', 'phone_taken');

        $this->assertSame(1, User::query()->where('phone', '+201001234567')->count());
    }

    public function test_the_number_of_a_clinic_account_cannot_be_registered_as_a_patient(): void
    {
        $provider = $this->makeProvider();
        $userId = $this->makeUser();

        DB::table('users')->where('id', $userId)->update(['phone' => '+201001234567']);
        $this->makeMembership($provider, $userId);

<<<<<<< ours
        $this->register()->assertStatus(422)->assertJsonPath('reason', 'phone_taken');
=======
        $response->assertCreated()
            ->assertJsonPath('user.phone', '+201001234567')
            ->assertJsonPath('user.name', 'منى فؤاد')
            ->assertJsonStructure(['token', 'user' => ['id', 'name', 'phone'], 'patient' => ['id', 'display_name']]);
>>>>>>> theirs

        // The clinic account is untouched: this door does not rewrite an existing row.
        $this->assertSame('Fixture User', (string) DB::table('users')->where('id', $userId)->value('name'));
        $this->assertNull(DB::table('users')->where('id', $userId)->value('password'));
    }

    public function test_a_number_that_is_not_a_number_is_refused(): void
    {
        $this->register(['phone' => 'not-a-number'])
            ->assertStatus(422)
            ->assertJsonPath('reason', 'phone_invalid');

        $this->assertSame(0, DB::table('users')->whereNotNull('phone')->count());
    }

    public function test_a_password_shorter_than_the_rule_is_refused(): void
    {
        $this->register(['password' => 'short'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('password');

        $this->assertSame(0, User::query()->where('phone', '+201001234567')->count());
    }

    public function test_registration_is_rate_limited_per_client_address(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->register(['phone' => '0100000'.str_pad((string) $i, 4, '0', STR_PAD_LEFT)])
                ->assertCreated();
        }

        $this->register(['phone' => '01000099999'])->assertStatus(429);
    }

    public function test_the_response_carries_no_password_and_no_hash(): void
    {
        $body = $this->register()->getContent();

        $this->assertIsString($body);
        $this->assertStringNotContainsString('Patient!Passw0rd2026', $body);
        $this->assertStringNotContainsString('$2y$', $body);
    }

    public function test_the_same_account_can_still_sign_in_with_a_code(): void
    {
        // A demo number, because the demo allowlist is the only way a test may read a
        // code; what is under test is that a password on the account does not close the
        // code door, and that a patient account may use it.
        $this->register(['phone' => '01001234567'])->assertCreated();

        $code = (string) $this->postJson('/api/v1/auth/patient/code', ['phone' => '01001234567'])
            ->assertOk()
            ->json('demo_code');

        $this->assertMatchesRegularExpression('/^[0-9]{6}$/', $code);

        $this->postJson('/api/v1/auth/patient/verify', ['phone' => '01001234567', 'code' => $code])
            ->assertOk()
            ->assertJsonPath('user.phone', '+201001234567');

        $this->assertSame(1, DB::table('users')->where('phone', '+201001234567')->count());
        $this->assertSame(1, DB::table('patients')->count());
    }
}
