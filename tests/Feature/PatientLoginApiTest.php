<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * A patient signs in with a phone number and a one-time code.
 *
 * The code is stored as an HMAC, works once, expires, and stops accepting attempts;
 * it is never in a response and never in a log, except for the numbers seeded for a
 * demo deployment. The token it returns carries the `patient` ability.
 */
final class PatientLoginApiTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        // The door answers 200 only when the code went: a provider that takes it.
        $this->acceptProviderMessages();

        // Signing in needs an account to sign into: registering is what makes one, and
        // this door answers a number no account holds with a refusal instead.
        $this->makeRegisteredPatient('+201001234567');
    }

    private function requestCode(string $phone): TestResponse
    {
        return $this->postJson('/api/v1/auth/patient/code', ['phone' => $phone]);
    }

    private function demoCode(string $phone): string
    {
        return (string) $this->requestCode($phone)->assertOk()->json('demo_code');
    }

    public function test_a_code_is_issued_for_a_local_number_and_normalised(): void
    {
        $response = $this->requestCode('0100 123 4567');

        $response->assertOk()
            ->assertJsonPath('phone', '+201001234567')
            ->assertJsonMissingPath('code');

        $code = (string) $response->json('demo_code');
        $this->assertMatchesRegularExpression('/^[0-9]{6}$/', $code);

        $row = DB::table('patient_login_codes')->where('phone', '+201001234567')->first();

        $this->assertNotNull($row);
        $this->assertNotSame($code, $row->code_hash);
        $this->assertSame(hash_hmac('sha256', $code, (string) config('app.key')), $row->code_hash);
    }

    public function test_a_number_outside_the_demo_list_is_never_answered_with_a_code(): void
    {
        $this->makeRegisteredPatient('+201009998877');

        $this->requestCode('01009998877')
            ->assertOk()
            ->assertJsonMissingPath('code')
            ->assertJsonMissingPath('demo_code');
    }

    public function test_the_right_code_signs_the_patient_in_and_creates_their_record(): void
    {
        $code = $this->demoCode('01001234567');

        $response = $this->postJson('/api/v1/auth/patient/verify', [
            'phone' => '01001234567',
            'code' => $code,
        ]);

        $response->assertOk()->assertJsonStructure(['token', 'user' => ['id', 'phone'], 'patient' => ['id']]);

        $this->assertSame('+201001234567', $response->json('user.phone'));
        $this->assertSame(1, DB::table('patients')->where('phone', '+201001234567')->count());
    }

    public function test_the_token_carries_the_patient_ability_and_nothing_more(): void
    {
        $code = $this->demoCode('01001234567');

        $token = (string) $this->postJson('/api/v1/auth/patient/verify', [
            'phone' => '01001234567',
            'code' => $code,
        ])->json('token');

        $row = PersonalAccessToken::findToken($token);

        $this->assertNotNull($row);
        $this->assertSame(['patient'], $row->abilities);
    }

    public function test_a_wrong_code_is_refused_and_counted(): void
    {
        $this->demoCode('01001234567');

        $this->postJson('/api/v1/auth/patient/verify', ['phone' => '01001234567', 'code' => '000000'])
            ->assertStatus(422);

        $this->assertSame(1, (int) DB::table('patient_login_codes')->value('attempts'));
    }

    public function test_a_code_stops_working_after_too_many_attempts(): void
    {
        $code = $this->demoCode('01001234567');

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/patient/verify', ['phone' => '01001234567', 'code' => '999999']);
        }

        $this->postJson('/api/v1/auth/patient/verify', ['phone' => '01001234567', 'code' => $code])
            ->assertStatus(422);
    }

    public function test_an_expired_code_is_refused(): void
    {
        $code = $this->demoCode('01001234567');

        DB::table('patient_login_codes')->update(['expires_at' => now()->subMinute()]);

        $this->postJson('/api/v1/auth/patient/verify', ['phone' => '01001234567', 'code' => $code])
            ->assertStatus(422);
    }

    public function test_a_code_works_once(): void
    {
        $code = $this->demoCode('01001234567');

        $this->postJson('/api/v1/auth/patient/verify', ['phone' => '01001234567', 'code' => $code])->assertOk();
        $this->postJson('/api/v1/auth/patient/verify', ['phone' => '01001234567', 'code' => $code])->assertStatus(422);
    }

    public function test_a_number_that_is_not_a_mobile_is_refused(): void
    {
        $this->requestCode('hello')->assertStatus(422);
    }

    public function test_a_second_code_inside_the_cooldown_is_refused(): void
    {
        $this->requestCode('01001234567')->assertOk();

        $this->requestCode('01001234567')
            ->assertStatus(429)
            ->assertJsonPath('reason', 'code_recently_sent');
    }

    public function test_wrong_guesses_are_budgeted_per_number_across_reissues(): void
    {
        $phone = '01001234567';

        // Three guesses for one number: the budget is what this test is about, and a
        // smaller one reaches it without also tripping the ten-a-minute limit that
        // guards this door per address. That limit is real, so the test works inside it.
        Config::set('patient_login.max_attempts_per_phone', 3);

        $this->demoCode($phone);

        for ($i = 0; $i < 3; $i++) {
            $this->postJson('/api/v1/auth/patient/verify', ['phone' => $phone, 'code' => '999999'])
                ->assertStatus(422);
        }

        // The request cooldown is not what this test is about: clear it so a new code
        // can be asked for, exactly as a patient would after a minute. The guess budget
        // is not cleared, because that is the count a reissue must not reset.
        RateLimiter::clear('patient-login:resend:sign_in:+201001234567');
        RateLimiter::clear('patient-login:hourly:sign_in:+201001234567');

        $this->demoCode($phone);

        $this->postJson('/api/v1/auth/patient/verify', ['phone' => $phone, 'code' => '999999'])
            ->assertStatus(429)
            ->assertJsonPath('reason', 'code_attempts_exhausted');
    }

    public function test_a_clinic_account_cannot_sign_in_through_the_patient_door(): void
    {
        $provider = $this->makeProvider();
        $userId = $this->makeUser();

        DB::table('users')->where('id', $userId)->update(['phone' => '+201112223344']);

        $this->makeMembership($provider, $userId);

        // Nothing was sent to this number and nothing will be: the door does not spend a
        // message on an account that signs in with a password, and it says so in the
        // status rather than pretending a code is on its way.
        $this->requestCode('01112223344')
            ->assertStatus(502)
            ->assertJsonPath('sent', false)
            ->assertJsonPath('error', 'code_not_sent')
            ->assertJsonMissingPath('demo_code');

        $this->postJson('/api/v1/auth/patient/verify', ['phone' => '01112223344', 'code' => '000000'])
            ->assertStatus(422);
    }

    public function test_a_suspended_account_is_not_reactivated_by_this_door(): void
    {
        User::query()->create([
            'name' => 'Suspended patient',
            'phone' => '+201112223344',
            'phone_verified_at' => now(),
            'account_status' => 'suspended',
        ]);

        $this->requestCode('01112223344')
            ->assertStatus(502)
            ->assertJsonPath('sent', false)
            ->assertJsonPath('error', 'code_not_sent')
            ->assertJsonMissingPath('demo_code');

        $this->postJson('/api/v1/auth/patient/verify', ['phone' => '01112223344', 'code' => '000000'])
            ->assertStatus(422);

        $this->assertSame(
            'suspended',
            (string) DB::table('users')->where('phone', '+201112223344')->value('account_status'),
        );
    }
}
