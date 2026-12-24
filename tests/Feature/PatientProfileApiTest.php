<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * The patient's profile over the API: the mobile app reads it and saves it.
 *
 * The phone is the sign-in handle, so a change to it moves the login with it and the
 * new number starts unverified. Nothing here reaches a booking.
 */
final class PatientProfileApiTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    /** A signed-in patient with their token and patient record. */
    private function signIn(string $phone = '01001234567'): array
    {
        // Signing in signs an account in; registering is what makes one.
        $this->makeRegisteredPatient('+20'.substr($phone, 1));

        $code = $this->postJson('/api/v1/auth/patient/code', ['phone' => $phone])->json('demo_code');

        $response = $this->postJson('/api/v1/auth/patient/verify', ['phone' => $phone, 'code' => $code]);

        return [
            'token' => (string) $response->json('token'),
            'user_id' => (string) $response->json('user.id'),
            'patient_id' => (string) $response->json('patient.id'),
        ];
    }

    private function headers(string $token): array
    {
        return ['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json'];
    }

    protected function setUp(): void
    {
        parent::setUp();

        // The door answers 200 only when the code went: a provider that takes it.
        $this->acceptProviderMessages();
    }

    public function test_a_signed_in_patient_reads_their_profile(): void
    {
        $session = $this->signIn();

        $response = $this->withHeaders($this->headers($session['token']))->getJson('/api/v1/patient/profile');

        $response->assertOk()
            ->assertJsonPath('patient.id', $session['patient_id'])
            ->assertJsonPath('patient.phone', '+201001234567')
            ->assertJsonPath('patient.date_of_birth', null)
            ->assertJsonPath('user.phone', '+201001234567');
    }

    public function test_the_name_the_date_of_birth_and_the_email_are_saved(): void
    {
        $session = $this->signIn();

        $response = $this->withHeaders($this->headers($session['token']))
            ->patchJson('/api/v1/patient/profile', [
                'display_name' => 'محمود رمضان',
                'date_of_birth' => '1996-07-28',
                'email' => 'mahmoud@example.com',
            ]);

        $response->assertOk()
            ->assertJsonPath('patient.display_name', 'محمود رمضان')
            ->assertJsonPath('patient.date_of_birth', '1996-07-28')
            ->assertJsonPath('patient.email', 'mahmoud@example.com');

        $row = DB::table('patients')->where('id', $session['patient_id'])->first();
        $this->assertSame('محمود رمضان', $row->display_name);
        $this->assertSame('1996-07-28', $row->date_of_birth);
    }

    public function test_a_new_phone_is_proved_before_it_becomes_the_sign_in_number(): void
    {
        $session = $this->signIn();

        $request = $this->withHeaders($this->headers($session['token']))
            ->patchJson('/api/v1/patient/profile', ['phone' => '0111 222 3344']);

        $request->assertStatus(202)
            ->assertJsonPath('phone_change_pending', true)
            ->assertJsonPath('phone', '+201112223344');

        // Nothing moved yet: the number that signs in is still the old one.
        $this->assertSame('+201001234567', (string) DB::table('users')->where('id', $session['user_id'])->value('phone'));

        $code = (string) $request->json('demo_code');
        $this->assertNotSame('', $code);

        // A wrong code changes nothing.
        $this->withHeaders($this->headers($session['token']))
            ->postJson('/api/v1/patient/profile/phone', ['phone' => '01112223344', 'code' => '000000'])
            ->assertStatus(422);

        $this->assertSame('+201001234567', (string) DB::table('users')->where('id', $session['user_id'])->value('phone'));

        // The right code moves the login onto the new number, proved.
        $this->withHeaders($this->headers($session['token']))
            ->postJson('/api/v1/patient/profile/phone', ['phone' => '01112223344', 'code' => $code])
            ->assertOk()
            ->assertJsonPath('patient.phone', '+201112223344')
            ->assertJsonPath('user.phone', '+201112223344');

        $user = User::query()->find($session['user_id']);
        $this->assertSame('+201112223344', $user->phone);
        $this->assertNotNull($user->phone_verified_at);

        // The new number signs the same patient in.
        $fresh = (string) $this->postJson('/api/v1/auth/patient/code', ['phone' => '01112223344'])->json('demo_code');
        $again = $this->postJson('/api/v1/auth/patient/verify', ['phone' => '01112223344', 'code' => $fresh]);

        $again->assertOk()->assertJsonPath('patient.id', $session['patient_id']);
    }

    public function test_a_record_the_centre_opened_is_claimed_at_sign_in(): void
    {
        // The desk took the number at the counter, as a person types it.
        $patientId = (string) Str::uuid();
        DB::table('patients')->insert([
            'id' => $patientId,
            'user_id' => null,
            'display_name' => 'اسم كتبه الكونتور',
            'phone' => '01001234567',
            'locale' => 'ar',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $user = User::query()->create([
            'name' => 'Patient',
            'phone' => '+201001234567',
            'phone_verified_at' => now(),
            'account_status' => 'active',
        ]);

        $token = $user->createToken('claim-test')->plainTextToken;

        // Signing in and filling the profile claims that record instead of making a
        // second file with the same number beside it.
        $this->withHeaders($this->headers($token))
            ->postJson('/api/v1/me/patient', ['display_name' => 'محمود', 'phone' => '01001234567'])
            ->assertOk()
            ->assertJsonPath('patient.id', $patientId)
            ->assertJsonPath('patient.claimed', true);

        $this->assertSame((string) $user->id, (string) DB::table('patients')->where('id', $patientId)->value('user_id'));
        $this->assertSame(1, DB::table('patients')->where('phone', 'like', '%01234567')->count());
    }

    public function test_a_phone_another_user_already_has_is_refused(): void
    {
        $session = $this->signIn();

        User::query()->create([
            'name' => 'Another patient',
            'phone' => '+201000000001',
            'phone_verified_at' => now(),
            'account_status' => 'active',
        ]);

        $this->withHeaders($this->headers($session['token']))
            ->patchJson('/api/v1/patient/profile', ['phone' => '01000000001'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('phone');

        $this->assertSame('+201001234567', DB::table('patients')->where('id', $session['patient_id'])->value('phone'));
    }

    public function test_an_invalid_phone_and_a_future_birth_date_are_refused(): void
    {
        $session = $this->signIn();

        $this->withHeaders($this->headers($session['token']))
            ->patchJson('/api/v1/patient/profile', ['phone' => 'not a phone'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('phone');

        $this->withHeaders($this->headers($session['token']))
            ->patchJson('/api/v1/patient/profile', ['date_of_birth' => '2030-01-01'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('date_of_birth');
    }

    public function test_a_patient_without_a_record_gets_a_not_found_and_guests_are_refused(): void
    {
        $this->getJson('/api/v1/patient/profile')->assertStatus(401);

        $user = User::query()->create([
            'name' => 'Staff',
            'email' => 'staff@example.com',
            'phone' => '+201000000002',
            'phone_verified_at' => now(),
            'account_status' => 'active',
        ]);

        $token = $user->createToken('test')->plainTextToken;

        $this->withHeaders($this->headers($token))
            ->getJson('/api/v1/patient/profile')
            ->assertStatus(404)
            ->assertJsonPath('reason', 'patient_profile_not_found');
    }

    public function test_the_birthdate_the_app_sends_is_stored_and_counted(): void
    {
        $session = $this->signIn();

        $response = $this->withHeaders($this->headers($session['token']))
            ->patchJson('/api/v1/patient/profile', ['birthdate' => '1996-07-28'])
            ->assertOk()
            ->assertJsonPath('patient.birthdate', '1996-07-28');

        $this->assertIsInt($response->json('patient.age'));
        $this->assertGreaterThanOrEqual(29, (int) $response->json('patient.age'));

        $this->assertSame(
            '1996-07-28',
            substr((string) DB::table('patients')->where('id', $session['patient_id'])->value('date_of_birth'), 0, 10),
        );

        // The read returns the same pair, so the app draws the account screen from one
        // shape whether it just saved or just opened.
        $this->withHeaders($this->headers($session['token']))
            ->getJson('/api/v1/patient/profile')
            ->assertOk()
            ->assertJsonPath('patient.birthdate', '1996-07-28')
            ->assertJsonStructure(['patient' => ['age']]);

        $this->withHeaders($this->headers($session['token']))
            ->patchJson('/api/v1/patient/profile', ['birthdate' => '2030-01-01'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('birthdate');
    }
}
