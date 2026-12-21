<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * How long the client must wait before it may offer "send it again".
 *
 * The screen used to count down the code's lifetime, so a patient who wanted a second
 * message was told to wait minutes for a door that answers in one minute. The answer now
 * carries the cooldown itself, and a second message inside it is refused.
 */
final class ResendWindowTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    private const PASSWORD = 'Patient!Passw0rd2026';

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();
        config([
            'services.authevo.key' => 'test-key',
            'deliveries.lazy_flush' => false,
            'throttles.patient_resend_cooldown_seconds' => 60,
        ]);
    }

    public function test_the_code_door_says_how_long_until_another_message(): void
    {
        $this->makeRegisteredPatient('+201001234567');

        $this->postJson('/api/v1/auth/patient/code', ['phone' => '01001234567'])
            ->assertOk()
            ->assertJsonPath('resend_after', 60);
    }

    public function test_registering_says_how_long_until_another_message(): void
    {
        $this->postJson('/api/v1/auth/patient/register', [
            'name' => 'منى فؤاد',
            'phone' => '01001234567',
            'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD,
            'birthdate' => '1990-05-04',
        ])->assertAccepted()->assertJsonPath('resend_after', 60);
    }

    public function test_a_second_message_inside_the_minute_is_refused_and_allowed_after_it(): void
    {
        $this->makeRegisteredPatient('+201001234567');

        $this->postJson('/api/v1/auth/patient/code', ['phone' => '01001234567'])->assertOk();

        $this->postJson('/api/v1/auth/patient/code', ['phone' => '01001234567'])
            ->assertStatus(429);

        // Exactly the window the answer names: one second past it, the door opens again.
        $this->travel(61)->seconds();

        $this->postJson('/api/v1/auth/patient/code', ['phone' => '01001234567'])->assertOk();
    }
}
