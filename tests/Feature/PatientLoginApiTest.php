<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Auth\PatientLogin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * A patient signs in with a phone number and a one-time code.
 *
 * The code is stored hashed, works once, expires, and stops accepting attempts; the
 * token it returns is the same bearer token every other route accepts.
 */
final class PatientLoginApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_code_is_issued_for_a_local_number_and_normalised(): void
    {
        $response = $this->postJson('/api/v1/auth/patient/code', ['phone' => '0100 123 4567']);

        $response->assertOk()->assertJsonPath('phone', '+201001234567');
        $this->assertNotEmpty($response->json('code'));

        $row = DB::table('patient_login_codes')->where('phone', '+201001234567')->first();

        $this->assertNotNull($row);
        $this->assertNotSame($response->json('code'), $row->code_hash);
    }

    public function test_the_right_code_signs_the_patient_in_and_creates_their_record(): void
    {
        $issued = $this->postJson('/api/v1/auth/patient/code', ['phone' => '01001234567'])->json('code');

        $response = $this->postJson('/api/v1/auth/patient/verify', [
            'phone' => '01001234567',
            'code' => $issued,
        ]);

        $response->assertOk()->assertJsonStructure(['token', 'user' => ['id', 'phone'], 'patient' => ['id']]);

        $this->assertSame('+201001234567', $response->json('user.phone'));
        $this->assertSame(1, DB::table('patients')->where('phone', '+201001234567')->count());
    }

    public function test_a_wrong_code_is_refused_and_counted(): void
    {
        $this->postJson('/api/v1/auth/patient/code', ['phone' => '01001234567']);

        $this->postJson('/api/v1/auth/patient/verify', ['phone' => '01001234567', 'code' => '0000'])
            ->assertStatus(422);

        $this->assertSame(1, (int) DB::table('patient_login_codes')->value('attempts'));
    }

    public function test_a_code_stops_working_after_too_many_attempts(): void
    {
        $code = $this->postJson('/api/v1/auth/patient/code', ['phone' => '01001234567'])->json('code');

        for ($i = 0; $i < PatientLogin::MAX_ATTEMPTS; $i++) {
            $this->postJson('/api/v1/auth/patient/verify', ['phone' => '01001234567', 'code' => '9999']);
        }

        $this->postJson('/api/v1/auth/patient/verify', ['phone' => '01001234567', 'code' => $code])
            ->assertStatus(422);
    }

    public function test_an_expired_code_is_refused(): void
    {
        $code = $this->postJson('/api/v1/auth/patient/code', ['phone' => '01001234567'])->json('code');

        DB::table('patient_login_codes')->update(['expires_at' => now()->subMinute()]);

        $this->postJson('/api/v1/auth/patient/verify', ['phone' => '01001234567', 'code' => $code])
            ->assertStatus(422);
    }

    public function test_a_code_works_once(): void
    {
        $code = $this->postJson('/api/v1/auth/patient/code', ['phone' => '01001234567'])->json('code');

        $this->postJson('/api/v1/auth/patient/verify', ['phone' => '01001234567', 'code' => $code])->assertOk();
        $this->postJson('/api/v1/auth/patient/verify', ['phone' => '01001234567', 'code' => $code])->assertStatus(422);
    }

    public function test_a_number_that_is_not_a_mobile_is_refused(): void
    {
        $this->postJson('/api/v1/auth/patient/code', ['phone' => 'hello'])->assertStatus(422);
    }
}
