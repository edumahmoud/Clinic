<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * Signing a patient in with the mobile number and the password they chose.
 *
 * Every failure answers the same way, so the door never says whether a number has an
 * account; a number with no account costs the same work as a wrong password; and an
 * account holding a clinic role is refused after the password matches, with the same
 * token rules the code door follows.
 */
final class PatientPasswordLoginApiTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    private const PASSWORD = 'Patient!Passw0rd2026';

    /** Registering is two steps: the code comes back to the number, then it is used. */
    private function register(string $phone = '0100 123 4567'): TestResponse
    {
        $started = $this->postJson('/api/v1/auth/patient/register', [
            'name' => 'منى فؤاد',
            'phone' => $phone,
            'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD,
            'birthdate' => '1990-05-04',
        ])->assertAccepted();

        return $this->postJson('/api/v1/auth/patient/register/verify', [
            'phone' => $phone,
            'code' => (string) $started->json('demo_code'),
        ]);
    }

    private function signIn(string $phone, string $password = self::PASSWORD): TestResponse
    {
        return $this->postJson('/api/v1/auth/patient/login', [
            'phone' => $phone,
            'password' => $password,
        ]);
    }

    protected function setUp(): void
    {
        parent::setUp();

        // The door answers 200 only when the code went: a provider that takes it.
        $this->acceptProviderMessages();
    }

    public function test_the_password_chosen_at_registration_signs_the_patient_in(): void
    {
        $this->register()->assertCreated();

        $response = $this->signIn('01001234567');

        $response->assertOk()
            ->assertJsonPath('user.phone', '+201001234567')
            ->assertJsonStructure(['token', 'user' => ['id', 'name', 'phone'], 'patient' => ['id']]);

        $row = PersonalAccessToken::findToken((string) $response->json('token'));

        $this->assertNotNull($row);
        $this->assertSame(['patient'], $row->abilities);

        $user = User::query()->where('phone', '+201001234567')->firstOrFail();

        $this->assertNotNull($user->last_authenticated_at);
    }

    public function test_a_wrong_password_and_an_unknown_number_answer_the_same_way(): void
    {
        $this->register()->assertCreated();

        $wrong = $this->signIn('01001234567', 'WrongPassword!2026');
        $unknown = $this->signIn('01009998877');

        $wrong->assertStatus(422)->assertJsonPath('reason', 'credentials_invalid');
        $unknown->assertStatus(422)->assertJsonPath('reason', 'credentials_invalid');

        // Same body, so the answer does not say which of the two was wrong.
        $this->assertSame($wrong->json(), $unknown->json());
    }

    public function test_a_clinic_account_is_refused_at_this_door(): void
    {
        $provider = $this->makeProvider();
        $userId = $this->makeUser();

        DB::table('users')->where('id', $userId)->update([
            'phone' => '+201001234567',
            'password' => Hash::make(self::PASSWORD),
        ]);
        $this->makeMembership($provider, $userId);

        $this->signIn('01001234567')
            ->assertStatus(403)
            ->assertJsonPath('reason', 'staff_account');
    }

    public function test_a_platform_account_is_refused_at_this_door(): void
    {
        $userId = $this->makeUser();

        DB::table('users')->where('id', $userId)->update([
            'phone' => '+201001234567',
            'password' => Hash::make(self::PASSWORD),
        ]);

        DB::table('platform_role_assignments')->insert([
            'id' => (string) Str::uuid(),
            'user_id' => $userId,
            'role' => 'platform_admin',
            'status' => 'active',
            'starts_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->signIn('01001234567')
            ->assertStatus(403)
            ->assertJsonPath('reason', 'staff_account');
    }

    public function test_a_suspended_account_is_refused_only_after_the_password_matches(): void
    {
        $userId = $this->makeUser();

        DB::table('users')->where('id', $userId)->update([
            'phone' => '+201001234567',
            'password' => Hash::make(self::PASSWORD),
            'account_status' => 'suspended',
        ]);

        // A wrong password still gets the ordinary answer, so suspension is not an oracle.
        $this->signIn('01001234567', 'WrongPassword!2026')
            ->assertStatus(422)
            ->assertJsonPath('reason', 'credentials_invalid');

        $this->signIn('01001234567')
            ->assertStatus(403)
            ->assertJsonPath('reason', 'account_inactive');
    }

    public function test_attempts_are_limited_for_a_number(): void
    {
        $this->register()->assertCreated();

        for ($i = 0; $i < 5; $i++) {
            $this->signIn('01001234567', 'WrongPassword!2026')->assertStatus(422);
        }

        // The right password does not get a fresh budget inside the window.
        $this->signIn('01001234567')->assertStatus(429)->assertJsonPath('reason', 'too_many_attempts');
    }

    public function test_an_account_with_no_password_is_refused(): void
    {
        // An account the code door created has no password at all.
        User::query()->create([
            'name' => 'مريض 4567',
            'phone' => '+201001234567',
            'phone_verified_at' => now(),
            'account_status' => 'active',
        ]);

        $this->signIn('01001234567')
            ->assertStatus(422)
            ->assertJsonPath('reason', 'credentials_invalid');
    }
}
