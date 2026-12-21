<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * A code that did not leave is not a success.
 *
 * The door used to answer 200 - and registering 202 - with `sent: false` when the
 * provider refused the message. A client that reads the status and not the body then
 * tells the patient to wait for a code nobody sent. So a message that did not go out is
 * a 502 carrying `error: code_not_sent` beside the reason it always carried.
 *
 * One refusal keeps its old answer: the provider refusing a second message inside its
 * own cooldown, because a code was accepted for that number moments ago and it is the
 * one the patient is waiting for.
 */
final class PatientCodeNotSentTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    private const PASSWORD = 'Patient!Passw0rd2026';

    private function providerAnswers(int $status, array $body): void
    {
        // A client of this test's own: a catch-all fake registered earlier would answer
        // for the provider and hide the refusal this test is about.
        Http::swap(new Factory);
        Http::fake(['*/v1/otp/deliver' => Http::response($body, $status)]);

        config(['services.authevo.key' => 'test-key', 'deliveries.lazy_flush' => false]);
    }

    private function register(array $overrides = [])
    {
        return $this->postJson('/api/v1/auth/patient/register', array_merge([
            'name' => 'منى فؤاد',
            'phone' => '01001234567',
            'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD,
            'birthdate' => '1990-05-04',
        ], $overrides));
    }

    public function test_a_code_the_provider_refused_is_a_502_not_a_hopeful_200(): void
    {
        $this->makeRegisteredPatient('+201555001111');
        $this->providerAnswers(500, ['error' => ['code' => 'SOMETHING_NEW']]);

        $response = $this->postJson('/api/v1/auth/patient/code', ['phone' => '+201555001111']);

        $response->assertStatus(502)
            ->assertJsonPath('error', 'code_not_sent')
            ->assertJsonPath('sent', false)
            ->assertJsonPath('reason', 'provider_refused')
            // The body is the one the door always answered with: nothing was taken away,
            // only the status was made honest.
            ->assertJsonStructure(['phone', 'delivery_id', 'expires_in', 'resend_after', 'sent', 'delivery', 'reason', 'message', 'provider_code', 'failure_reason', 'error']);
    }

    public function test_registering_answers_502_when_the_code_did_not_leave(): void
    {
        $this->providerAnswers(422, ['error' => ['code' => 'INVALID_PHONE']]);

        $response = $this->register();

        $response->assertStatus(502)
            ->assertJsonPath('error', 'code_not_sent')
            ->assertJsonPath('sent', false)
            ->assertJsonPath('delivery', 'failed')
            ->assertJsonPath('reason', 'provider_number_unreachable');
    }

    public function test_a_provider_cooldown_is_still_a_code_that_went(): void
    {
        $this->makeRegisteredPatient('+201555001222');
        $this->providerAnswers(429, ['error' => ['code' => 'RATE_LIMIT_EXCEEDED']]);

        // A code was accepted for this number moments ago; the provider is refusing a
        // second one inside its own window. That is not a failure the patient can act on.
        $this->postJson('/api/v1/auth/patient/code', ['phone' => '+201555001222'])
            ->assertOk()
            ->assertJsonPath('sent', true)
            ->assertJsonMissingPath('error');
    }

    public function test_registering_inside_the_provider_cooldown_is_still_accepted(): void
    {
        $this->providerAnswers(429, ['error' => ['code' => 'RATE_LIMIT_EXCEEDED']]);

        $this->register()
            ->assertStatus(202)
            ->assertJsonPath('sent', true)
            ->assertJsonMissingPath('error');
    }

    public function test_a_message_the_provider_took_is_a_200_and_a_202(): void
    {
        $this->makeRegisteredPatient('+201555001333');
        $this->providerAnswers(200, ['data' => ['message_id' => 'msg-1']]);

        $this->postJson('/api/v1/auth/patient/code', ['phone' => '+201555001333'])
            ->assertOk()
            ->assertJsonPath('sent', true)
            ->assertJsonMissingPath('error');

        $this->register()
            ->assertStatus(202)
            ->assertJsonPath('sent', true)
            ->assertJsonMissingPath('error');
    }
}
