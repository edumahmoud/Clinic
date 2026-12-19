<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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

    /** A signed-in patient with their token and patient record. */
    private function signIn(string $phone = '01001234567'): array
    {
        $code = $this->postJson('/api/v1/auth/patient/code', ['phone' => $phone])->json('code');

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

    public function test_a_new_phone_becomes_the_sign_in_number_and_is_unverified(): void
    {
        $session = $this->signIn();

        $this->withHeaders($this->headers($session['token']))
            ->patchJson('/api/v1/patient/profile', ['phone' => '0111 222 3344'])
            ->assertOk()
            ->assertJsonPath('patient.phone', '+201112223344')
            ->assertJsonPath('user.phone', '+201112223344');

        $user = User::query()->find($session['user_id']);
        $this->assertSame('+201112223344', $user->phone);
        $this->assertNull($user->phone_verified_at);

        // The new number signs the same patient in.
        $code = $this->postJson('/api/v1/auth/patient/code', ['phone' => '01112223344'])->json('code');
        $again = $this->postJson('/api/v1/auth/patient/verify', ['phone' => '01112223344', 'code' => $code]);

        $again->assertOk()->assertJsonPath('patient.id', $session['patient_id']);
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
}
