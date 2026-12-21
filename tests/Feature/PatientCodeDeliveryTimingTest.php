<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Auth\PatientCodeDispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * The request that asks for a code is the request that sends it.
 *
 * This deployment has no queue worker: nothing outlives the request that wrote the
 * message. So the patient door drains the outbox itself - the code request sends the
 * code it just wrote, and the status poll pushes out what an earlier request left - and
 * the internal flush door stays for a cron, and for the ordinary requests that find a
 * message waiting. Each test below is one of those promises.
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

    public function test_registering_sends_the_code_in_the_request_that_asked_for_it(): void
    {
        // A client of this test's own: the suite's catch-all fake is registered first
        // and would answer for the provider, which is the same shadowing that hid the
        // cooldown refusal below.
        Http::swap(new Factory);
        Http::fake([
            '*otp/deliver*' => Http::response(['data' => ['message_id' => 'msg-1']], 200),
        ]);

        $response = $this->postJson('/api/v1/auth/patient/register', [
            'name' => 'منى فؤاد',
            'phone' => '01001234567',
            'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD,
            'birthdate' => '1990-05-04',
        ]);

        $response->assertAccepted()
            ->assertJsonPath('delivery', 'sent')
            ->assertJsonPath('sent', true);

        // The provider was called by this request, not by a cron later on.
        Http::assertSentCount(1);

        $row = DB::table('patient_registration_intents')->where('phone', '+201001234567')->first();

        $this->assertSame('sent', (string) $row->delivery_status);
        $this->assertSame('msg-1', (string) $row->authevo_message_id);
        $this->assertNotNull($response->json('delivery_id'));
    }

    public function test_a_provider_failure_is_answered_with_its_reason(): void
    {
        Http::swap(new Factory);
        Http::fake([
            '*otp/deliver*' => Http::response(['error' => ['code' => 'INVALID_PHONE']], 422),
        ]);

        $response = $this->postJson('/api/v1/auth/patient/register', [
            'name' => 'منى فؤاد',
            'phone' => '01001234567',
            'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD,
            'birthdate' => '1990-05-04',
        ]);

        // The answer is the failure, not a hopeful "sent". The client is told the reason
        // in the closed set (a number the provider could not deliver to), and the
        // provider's own word travels beside it, unmapped, for support.
        $response->assertStatus(502)
            ->assertJsonPath('delivery', 'failed')
            ->assertJsonPath('sent', false)
            ->assertJsonPath('error', 'code_not_sent')
            ->assertJsonPath('reason', 'provider_number_unreachable')
            ->assertJsonPath('provider_code', 'INVALID_PHONE')
            ->assertJsonPath('failure_reason', 'provider_number_unreachable');

        $row = DB::table('patient_registration_intents')->where('phone', '+201001234567')->first();

        $this->assertSame('failed', (string) $row->delivery_status);
        $this->assertSame('INVALID_PHONE', (string) $row->failure_reason);
    }

    public function test_the_sign_in_code_is_sent_by_the_request_that_asks_for_it(): void
    {
        $this->makeRegisteredPatient('+201001234567');

        $this->postJson('/api/v1/auth/patient/code', ['phone' => '01001234567'])
            ->assertOk()
            ->assertJsonPath('sent', true);

        // Nothing sends this later: there is no worker, and a patient waiting on a code
        // screen is not traffic this application can count on. The door drains itself.
        Http::assertSentCount(1);

        $this->assertSame(
            'sent',
            (string) DB::table('patient_login_codes')->where('phone', '+201001234567')->value('delivery_status')
        );
    }

    public function test_the_flush_sends_what_the_request_left_waiting(): void
    {
        $this->postJson('/api/v1/auth/patient/register', [
            'name' => 'منى فؤاد',
            'phone' => '01001234567',
            'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD,
            'birthdate' => '1990-05-04',
        ])->assertAccepted();

        // The shape a request that died leaves behind: the message written, nothing
        // sent. The cron is the net under it.
        $this->leaveOneWaiting('+201001234567');

        $this->withHeader('X-Delivery-Token', self::TOKEN)
            ->postJson('/api/v1/internal/deliveries/flush')
            ->assertOk()
            ->assertJsonPath('flushed.sent', 1);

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
            'birthdate' => '1990-05-04',
        ])->assertAccepted();

        $this->leaveOneWaiting('+201001234567');

        $this->withHeader('X-Delivery-Token', self::TOKEN)
            ->postJson('/api/v1/internal/deliveries/flush')
            ->assertOk();

        $this->withHeader('X-Delivery-Token', self::TOKEN)
            ->postJson('/api/v1/internal/deliveries/flush')
            ->assertOk()
            ->assertJsonPath('flushed.sent', 0);
    }

    public function test_the_flush_door_is_shut_without_the_token(): void
    {
        $this->postJson('/api/v1/internal/deliveries/flush')->assertForbidden();

        $this->withHeader('X-Delivery-Token', 'not-the-token')
            ->postJson('/api/v1/internal/deliveries/flush')
            ->assertForbidden();

        Http::assertNothingSent();
    }

    public function test_the_delivery_status_flushes_what_it_reads(): void
    {
        $id = $this->postJson('/api/v1/auth/patient/register', [
            'name' => 'منى فؤاد',
            'phone' => '01001234567',
            'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD,
            'birthdate' => '1990-05-04',
        ])->assertAccepted()->json('delivery_id');

        // The code went out with the registration itself, so the poll confirms it
        // rather than being what pushes it.
        $this->getJson('/api/v1/auth/patient/delivery-status?delivery_id='.$id)
            ->assertOk()
            ->assertJsonPath('delivery', 'sent');

        $this->getJson('/api/v1/auth/patient/delivery-status?delivery_id=00000000-0000-0000-0000-000000000000')
            ->assertNotFound();
    }

    /** A message written to a row and never sent: what a request that died leaves. */
    private function leaveOneWaiting(string $phone): void
    {
        $id = (string) DB::table('patient_registration_intents')->where('phone', $phone)->value('id');

        DB::table('patient_registration_intents')->where('id', $id)->update([
            'delivery_status' => 'pending',
            'authevo_message_id' => null,
        ]);

        app(PatientCodeDispatcher::class)->queue(
            PatientCodeDispatcher::REGISTRATION,
            $id,
            $phone,
            '123456',
        );
    }

    public function test_a_provider_cooldown_is_not_a_failed_code(): void
    {
        // A client of this test's own. The suite's fake is registered first and answers
        // 200 to every send, and the first registered stub wins - so the refusal below
        // never reached the dispatcher and the code was never asked to handle it.
        Http::swap(new Factory);

        // Every send is refused the way the provider refuses one inside its cooldown
        // window. A patient waiting on the code must not be told it failed.
        Http::fake(function ($request) {
            if (! str_contains($request->url(), 'otp/deliver')) {
                return Http::response(['data' => ['status' => 'sent']], 200);
            }

            return Http::response(['error' => ['code' => 'RATE_LIMIT_EXCEEDED']], 429);
        });

        $this->makeRegisteredPatient('+201001234567');

        $this->postJson('/api/v1/auth/patient/code', ['phone' => '01001234567'])->assertOk();

        $row = DB::table('patient_login_codes')->where('phone', '+201001234567')->first();

        $this->assertSame('sent', (string) $row->delivery_status);
        $this->assertSame('provider_rate_limited', (string) $row->failure_reason);
    }
}
