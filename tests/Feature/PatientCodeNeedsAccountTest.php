<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Auth\PatientLogin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * The code door signs an account in; it never opens one.
 *
 * A number no account holds is answered with a refusal the patient can act on - "this
 * number is not registered, sign up first" - and nothing is written for it: no account,
 * no patient record, and no message spent on a code that would have signed it into an
 * account invented behind its back. Registering stays the one door that creates one.
 */
final class PatientCodeNeedsAccountTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    private const PASSWORD = 'Patient!Passw0rd2026';

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();
        config(['services.authevo.key' => 'test-key', 'deliveries.lazy_flush' => false]);
    }

    public function test_a_number_no_account_holds_is_refused_and_nothing_is_written(): void
    {
        $response = $this->postJson('/api/v1/auth/patient/code', ['phone' => '01555000777']);

        // A client error with a body it can show: not a 500, and not a hopeful 200
        // carrying `sent: false` for a code nobody was ever going to receive.
        $response->assertStatus(422)
            ->assertJsonPath('reason', PatientLogin::PHONE_NOT_REGISTERED)
            ->assertJsonPath('message', __('errors.patient.phone_not_registered'));

        // Nothing was created for the number, and no message was spent on it.
        $this->assertSame(0, DB::table('users')->where('phone', '+201555000777')->count());
        $this->assertSame(0, DB::table('patients')->where('phone', '+201555000777')->count());
        $this->assertSame(0, DB::table('patient_login_codes')->where('phone', '+201555000777')->count());
        Http::assertNothingSent();
    }

    public function test_the_patient_reads_what_to_do_next_in_their_own_language(): void
    {
        app()->setLocale('ar');
        $arabic = __('errors.patient.phone_not_registered');

        app()->setLocale('en');
        $english = __('errors.patient.phone_not_registered');

        app()->setLocale('ar');

        $this->assertNotSame('errors.patient.phone_not_registered', $arabic);
        $this->assertNotSame('errors.patient.phone_not_registered', $english);
        $this->assertNotSame($arabic, $english);
        $this->assertSame('هذا الرقم غير مسجل. سجّل حسابك أولًا.', $arabic);
    }

    public function test_an_unregistered_number_is_refused_twice_and_spends_no_budget(): void
    {
        // The question "may this number use this door" is answered before "how often has
        // it asked": a stranger gets the sentence about registering both times, and the
        // second call is not told it asked a moment ago when it never asked at all.
        for ($attempt = 0; $attempt < 2; $attempt++) {
            $this->postJson('/api/v1/auth/patient/code', ['phone' => '01555000888'])
                ->assertStatus(422)
                ->assertJsonPath('reason', PatientLogin::PHONE_NOT_REGISTERED);
        }

        // Nothing was counted for the number, so its budget is untouched - and the same
        // number, once it has an account, still gets its first code at once.
        $this->assertSame(0, RateLimiter::attempts('patient-login:resend:'.PatientLogin::SIGN_IN.':+201555000888'));
        $this->assertSame(0, RateLimiter::attempts('patient-login:hourly:'.PatientLogin::SIGN_IN.':+201555000888'));

        $this->makeRegisteredPatient('+201555000888');

        $this->postJson('/api/v1/auth/patient/code', ['phone' => '01555000888'])
            ->assertOk()
            ->assertJsonPath('sent', true);
    }

    public function test_a_registered_number_still_gets_its_code_and_signs_in(): void
    {
        $userId = $this->makeRegisteredPatient('+201001234567');

        $issued = $this->postJson('/api/v1/auth/patient/code', ['phone' => '01001234567']);

        $issued->assertOk()->assertJsonPath('sent', true);

        $this->assertNotNull(
            DB::table('patient_login_codes')->where('phone', '+201001234567')->first()
        );

        $this->postJson('/api/v1/auth/patient/verify', [
            'phone' => '01001234567',
            'code' => (string) $issued->json('demo_code'),
        ])->assertOk()->assertJsonStructure(['token', 'user' => ['id'], 'patient' => ['id']]);

        // The door still signs an existing account in, and still hands it a patient
        // record: what it stopped doing is inventing the account.
        $this->assertSame(1, DB::table('users')->where('phone', '+201001234567')->count());
        $this->assertSame($userId, (string) DB::table('users')->where('phone', '+201001234567')->value('id'));
    }

    public function test_verifying_a_number_no_account_holds_does_not_create_one(): void
    {
        // The shape a code stored before this rule leaves behind: a row for a number
        // that has no account. Answering it must not be what opens the account.
        DB::table('patient_login_codes')->insert([
            'id' => (string) Str::uuid(),
            'phone' => '+201555000999',
            'purpose' => PatientLogin::SIGN_IN,
            'code_hash' => hash_hmac('sha256', '123456', (string) config('app.key')),
            'attempts' => 0,
            'delivery_status' => 'sent',
            'expires_at' => now()->addMinutes(5),
            'consumed_at' => null,
            'created_at' => now(),
        ]);

        $this->postJson('/api/v1/auth/patient/verify', ['phone' => '01555000999', 'code' => '123456'])
            ->assertStatus(422)
            ->assertJsonPath('reason', PatientLogin::PHONE_NOT_REGISTERED)
            ->assertJsonPath('message', __('errors.patient.phone_not_registered'));

        $this->assertSame(0, DB::table('users')->where('phone', '+201555000999')->count());
        $this->assertSame(0, DB::table('patients')->where('phone', '+201555000999')->count());
    }

    public function test_registering_is_still_the_door_that_creates_the_account(): void
    {
        $started = $this->postJson('/api/v1/auth/patient/register', [
            'name' => 'منى فؤاد',
            'phone' => '01001234567',
            'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD,
            'birthdate' => '1990-05-04',
        ])->assertAccepted();

        $this->assertSame(0, DB::table('users')->where('phone', '+201001234567')->count());

        $this->postJson('/api/v1/auth/patient/register/verify', [
            'phone' => '01001234567',
            'code' => (string) $started->json('demo_code'),
        ])->assertCreated();

        $this->assertSame(1, DB::table('users')->where('phone', '+201001234567')->count());
        $this->assertSame(1, DB::table('patients')->where('phone', '+201001234567')->count());

        // And the number it just created signs in at the code door from then on.
        $this->postJson('/api/v1/auth/patient/code', ['phone' => '01001234567'])
            ->assertOk()
            ->assertJsonPath('sent', true);
    }
}
