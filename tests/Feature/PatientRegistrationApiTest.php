<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * A patient creates their own account from the mobile app, and the number proves
 * itself first.
 *
 * Registering is two steps: the number asks for a code, the code is delivered over
 * WhatsApp, and only that code creates the account. Nothing is written before it comes
 * back, so a mistyped number never becomes an account and phone_verified_at is a fact.
 */
final class PatientRegistrationApiTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    private const PASSWORD = 'Patient!Passw0rd2026';

    /**
     * @param  array<string, string>  $overrides
     */
    private function start(array $overrides = []): TestResponse
    {
        return $this->postJson('/api/v1/auth/patient/register', array_merge([
            'name' => 'منى فؤاد',
            'phone' => '0100 123 4567',
            'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD,
        ], $overrides));
    }

    private function verify(string $phone, string $code): TestResponse
<<<<<<< ours
    {
        return $this->postJson('/api/v1/auth/patient/register/verify', [
            'phone' => $phone,
            'code' => $code,
        ]);
    }

    public function test_registering_starts_with_a_code_and_creates_nothing(): void
    {
        $response = $this->start();

        $response->assertAccepted()
            ->assertJsonPath('phone', '+201001234567')
            ->assertJsonPath('sent', true)
            ->assertJsonStructure(['phone', 'expires_at', 'sent', 'demo_code']);

        // No account, no patient record: the number has not proved itself yet.
        $this->assertSame(0, DB::table('users')->where('phone', '+201001234567')->count());
        $this->assertSame(0, DB::table('patients')->count());

        $intent = (array) DB::table('patient_registration_intents')->where('phone', '+201001234567')->first();
        $this->assertNotNull($intent);
        $this->assertNotSame((string) $response->json('demo_code'), $intent['code_hash']);
        $this->assertTrue(Hash::check(self::PASSWORD, (string) $intent['password_hash']));
    }

    public function test_the_code_creates_the_account_with_a_verified_number(): void
    {
        $code = (string) $this->start()->assertAccepted()->json('demo_code');

        $response = $this->verify('0100 123 4567', $code);

=======
    {
        return $this->postJson('/api/v1/auth/patient/register/verify', [
            'phone' => $phone,
            'code' => $code,
        ]);
    }

    public function test_registering_starts_with_a_code_and_creates_nothing(): void
    {
        $response = $this->start();

        $response->assertAccepted()
            ->assertJsonPath('phone', '+201001234567')
            ->assertJsonStructure(['phone', 'expires_at', 'sent', 'demo_code']);

        // The demo deployment answers a seeded number with its code; no message leaves
        // the test environment, which is what `sent` reports.
        $this->assertMatchesRegularExpression('/^[0-9]{6}$/', (string) $response->json('demo_code'));

        // No account, no patient record: the number has not proved itself yet.
        $this->assertSame(0, DB::table('users')->where('phone', '+201001234567')->count());
        $this->assertSame(0, DB::table('patients')->count());

        $intent = (array) DB::table('patient_registration_intents')->where('phone', '+201001234567')->first();
        $this->assertNotNull($intent);
        $this->assertNotSame((string) $response->json('demo_code'), $intent['code_hash']);
        $this->assertTrue(Hash::check(self::PASSWORD, (string) $intent['password_hash']));
    }

    public function test_the_code_creates_the_account_with_a_verified_number(): void
    {
        $code = (string) $this->start()->assertAccepted()->json('demo_code');

        $response = $this->verify('0100 123 4567', $code);

>>>>>>> theirs
        $response->assertCreated()
            ->assertJsonPath('user.phone', '+201001234567')
            ->assertJsonPath('user.name', 'منى فؤاد')
            ->assertJsonStructure(['token', 'user' => ['id', 'name', 'phone'], 'patient' => ['id', 'display_name']]);

        $user = User::query()->where('phone', '+201001234567')->firstOrFail();
        $this->assertNotNull($user->phone_verified_at);
        $this->assertTrue(Hash::check(self::PASSWORD, (string) $user->password));
        $this->assertNotNull(DB::table('patients')->where('user_id', (string) $user->id)->first());
        $this->assertNotNull(DB::table('patient_registration_intents')->where('phone', '+201001234567')->value('consumed_at'));
    }

    public function test_a_wrong_code_is_refused_and_counted(): void
    {
        $this->start()->assertAccepted();

        $this->verify('01001234567', '999999')
            ->assertStatus(422)
            ->assertJsonPath('reason', 'code_invalid');

        $this->assertSame(1, (int) DB::table('patient_registration_intents')->where('phone', '+201001234567')->value('attempts'));
        $this->assertSame(0, DB::table('users')->where('phone', '+201001234567')->count());
    }

    public function test_the_password_must_be_confirmed_on_the_server(): void
    {
        $response = $this->postJson('/api/v1/auth/patient/register', [
            'name' => 'منى فؤاد',
            'phone' => '01001234567',
            'password' => self::PASSWORD,
        ]);

        $response->assertStatus(422)->assertJsonValidationErrors('password');
        $this->assertSame(0, DB::table('patient_registration_intents')->count());
    }

    public function test_a_number_that_already_has_an_account_is_refused(): void
    {
        $userId = $this->makeUser();
        DB::table('users')->where('id', $userId)->update(['phone' => '+201001234567']);

        $this->start()->assertStatus(422)->assertJsonPath('reason', 'phone_taken');

        $this->assertSame(0, DB::table('patient_registration_intents')->count());
    }
}
