<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * The answer is the row, and the message leaves from outside the request.
 *
 * The provider takes seconds to accept a message, and the platform this runs on sends
 * the body only when the request's process ends: work left in the request is time the
 * patient spends looking at a spinner. So the request writes the message and answers,
 * and the flush sends it - from the cron door, or from an ordinary request that finds
 * it waiting. Each test below is one of those promises.
 */
final class PatientCodeDeliveryTimingTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    private const PASSWORD = 'Patient!Passw0rd2026';

    private const TOKEN = 'flush-token-for-tests';

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();
        config([
            'services.authevo.key' => 'test-key',
            'deliveries.flush_token' => self::TOKEN,
            'deliveries.lazy_flush' => false,
        ]);
    }

    public function test_registering_answers_without_calling_the_provider(): void
    {
        $response = $this->postJson('/api/v1/auth/patient/register', [
            'name' => 'منى فؤاد',
            'phone' => '01001234567',
            'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD,
        ]);

        $response->assertAccepted()
            ->assertJsonPath('delivery', 'queued')
            ->assertJsonPath('sent', true);

        // Nothing left the request: the provider is called by the flush, later.
        Http::assertNothingSent();

        $this->assertSame(
            'pending',
            (string) DB::table('patient_registration_intents')->where('phone', '+201001234567')->value('delivery_status')
        );
        $this->assertNotNull($response->json('delivery_id'));
    }

    public function test_the_sign_in_code_answers_without_calling_the_provider(): void
    {
        $this->postJson('/api/v1/auth/patient/code', ['phone' => '01001234567'])
            ->assertOk()
            ->assertJsonPath('sent', true);

        Http::assertNothingSent();
    }

    public function test_the_flush_sends_what_the_request_left_waiting(): void
    {
        $this->postJson('/api/v1/auth/patient/register', [
            'name' => 'منى فؤاد',
            'phone' => '01001234567',
            'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD,
        ])->assertAccepted();

        $this->withHeader('X-Delivery-Token', self::TOKEN)
            ->postJson('/api/v1/internal/deliveries/flush')
            ->assertOk()
            ->assertJsonPath('flushed.sent', 1);

        Http::assertSentCount(1);

        $row = DB::table('patient_registration_intents')->where('phone', '+201001234567')->first();

        $this->assertSame('sent', (string) $row->delivery_status);
        // The message is not kept once it has gone.
        $this->assertNull($row->delivery_payload);
    }

    public function test_a_second_flush_sends_nothing_again(): void
    {
        $this->postJson('/api/v1/auth/patient/register', [
            'name' => 'منى فؤاد',
            'phone' => '01001234567',
            'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD,
        ])->assertAccepted();

        $this->withHeader('X-Delivery-Token', self::TOKEN)
            ->postJson('/api/v1/internal/deliveries/flush')
            ->assertOk();

        $this->withHeader('X-Delivery-Token', self::TOKEN)
            ->postJson('/api/v1/internal/deliveries/flush')
            ->assertOk()
            ->assertJsonPath('flushed.sent', 0);

        Http::assertSentCount(1);
    }

    public function test_the_flush_door_is_shut_without_the_token(): void
    {
        $this->postJson('/api/v1/internal/deliveries/flush')->assertForbidden();

        $this->withHeader('X-Delivery-Token', 'not-the-token')
            ->postJson('/api/v1/internal/deliveries/flush')
            ->assertForbidden();

        Http::assertNothingSent();
    }

    public function test_the_delivery_status_is_readable_by_the_id_the_client_was_given(): void
    {
        $id = $this->postJson('/api/v1/auth/patient/register', [
            'name' => 'منى فؤاد',
            'phone' => '01001234567',
            'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD,
        ])->assertAccepted()->json('delivery_id');

        $this->getJson('/api/v1/auth/patient/delivery-status?delivery_id='.$id)
            ->assertOk()
            ->assertJsonPath('delivery', 'pending');

        $this->withHeader('X-Delivery-Token', self::TOKEN)
            ->postJson('/api/v1/internal/deliveries/flush')
            ->assertOk();

        $this->getJson('/api/v1/auth/patient/delivery-status?delivery_id='.$id)
            ->assertOk()
            ->assertJsonPath('delivery', 'sent');

        $this->getJson('/api/v1/auth/patient/delivery-status?delivery_id=00000000-0000-0000-0000-000000000000')
            ->assertNotFound();
    }
}
