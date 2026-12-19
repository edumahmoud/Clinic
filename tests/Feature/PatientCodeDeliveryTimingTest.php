<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Auth\PatientCodeDispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * The code is answered at once and sent afterwards.
 *
 * The provider takes seconds to accept a message, and a patient on a phone does not
 * wait: the endpoint answers with the row it wrote, the attempt happens after the
 * response, and its outcome lands on that row - `pending`, `sent` or `failed` - so a
 * delivery that did not happen is a recorded fact rather than a lost error.
 */
final class PatientCodeDeliveryTimingTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    private const PASSWORD = 'Patient!Passw0rd2026';

    public function test_registering_answers_before_any_message_is_sent(): void
    {
        Http::fake();
        config(['services.authevo.key' => 'test-key']);

        $this->postJson('/api/v1/auth/patient/register', [
            'name' => 'منى فؤاد',
            'phone' => '01001234567',
            'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD,
        ])->assertAccepted()->assertJsonPath('delivery', 'queued');

<<<<<<< ours
        // Nothing left the request: the provider is called after the response.
        Http::assertNothingSent();

        $this->assertSame(
            'pending',
            (string) DB::table('patient_registration_intents')->where('phone', '+201001234567')->value('delivery_status')
        );
=======
        // The answer is the row, not the provider's round trip: the endpoint reports the
        // message as queued, and the row carries the outcome the deferred attempt wrote.
        $this->assertSame(
            1,
            DB::table('patient_registration_intents')->where('phone', '+201001234567')->count()
        );

        Http::assertSentCount(1);
        Http::assertSent(static fn ($request): bool => str_contains($request->url(), '/v1/otp/deliver'));
>>>>>>> theirs
    }

    public function test_the_sign_in_code_answers_before_any_message_is_sent(): void
    {
        Http::fake();
        config(['services.authevo.key' => 'test-key']);

<<<<<<< ours
        $this->postJson('/api/v1/auth/patient/code', ['phone' => '01001234567'])->assertOk();

        Http::assertNothingSent();

        $this->assertSame(
            'pending',
            (string) DB::table('patient_login_codes')->where('phone', '+201001234567')->value('delivery_status')
        );
=======
        $this->postJson('/api/v1/auth/patient/code', ['phone' => '01001234567'])
            ->assertOk()
            ->assertJsonPath('sent', true);

        $this->assertSame(
            1,
            DB::table('patient_login_codes')->where('phone', '+201001234567')->count()
        );

        Http::assertSentCount(1);
>>>>>>> theirs
    }

    public function test_a_delivered_code_is_recorded_as_sent(): void
    {
        Http::fake(['*' => Http::response(['data' => ['message_id' => 'msg-1']], 200)]);
        config(['services.authevo.key' => 'test-key']);

        $id = $this->intent();

        $status = app(PatientCodeDispatcher::class)->deliverAndRecord(
            PatientCodeDispatcher::REGISTRATION,
            $id,
            '+201001234567',
            '123456',
        );

        $this->assertSame('sent', $status);
        $this->assertSame('sent', (string) DB::table('patient_registration_intents')->where('id', $id)->value('delivery_status'));
    }

    public function test_a_failed_delivery_is_recorded_on_the_row(): void
    {
        Http::fake(['*' => Http::response(['message' => 'nope'], 500)]);
        config(['services.authevo.key' => 'test-key']);

        $id = $this->intent();

        $status = app(PatientCodeDispatcher::class)->deliverAndRecord(
            PatientCodeDispatcher::REGISTRATION,
            $id,
            '+201001234567',
            '123456',
        );

        $this->assertSame('failed', $status);
        $this->assertSame('failed', (string) DB::table('patient_registration_intents')->where('id', $id)->value('delivery_status'));
    }

    /** An intent row, as registering writes it before the response. */
    private function intent(): string
    {
        $id = (string) \Illuminate\Support\Str::uuid();

        DB::table('patient_registration_intents')->insert([
            'id' => $id,
            'phone' => '+201001234567',
            'name' => 'منى فؤاد',
            'password_hash' => bcrypt(self::PASSWORD),
            'code_hash' => hash_hmac('sha256', '123456', (string) config('app.key')),
            'attempts' => 0,
            'delivery_status' => 'pending',
            'expires_at' => now()->addMinutes(5),
            'consumed_at' => null,
            'created_at' => now(),
        ]);

        return $id;
    }
}
