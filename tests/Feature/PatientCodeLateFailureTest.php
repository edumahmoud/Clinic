<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * A message the provider accepted is not the same as a message WhatsApp took.
 *
 * Authevo answers "sent" and announces a failure a while later, so the row keeps the
 * provider's message id and is asked about again after a couple of minutes. What the
 * client polls is the corrected row, never the word the send left behind.
 */
final class PatientCodeLateFailureTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    private const PASSWORD = 'Patient!Passw0rd2026';

    private const TOKEN = 'flush-token-for-tests';

    /** What the provider currently says about a message it already accepted. */
    private ?array $providerState = null;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.authevo.key' => 'test-key',
            'deliveries.flush_token' => self::TOKEN,
            'deliveries.lazy_flush' => false,
        ]);
    }

    public function test_the_provider_message_id_stays_on_the_row_after_sending(): void
    {
        $this->fakeProvider('sent');

        $this->register();

        $this->withHeader('X-Delivery-Token', self::TOKEN)
            ->postJson('/api/v1/internal/deliveries/flush')
            ->assertOk()
            ->assertJsonPath('flushed.sent', 1);

        $row = DB::table('patient_registration_intents')->where('phone', '+201001234567')->first();

        $this->assertSame('sent', (string) $row->delivery_status);
        $this->assertSame('msg-1', (string) $row->authevo_message_id);
    }

    public function test_a_failure_the_provider_announces_later_corrects_the_row(): void
    {
        $this->fakeProvider('sent');
        $this->register();

        $this->withHeader('X-Delivery-Token', self::TOKEN)
            ->postJson('/api/v1/internal/deliveries/flush')
            ->assertOk();

        // Two minutes later, with nothing in the request that sent it left running.
        DB::table('patient_registration_intents')
            ->where('phone', '+201001234567')
            ->update(['created_at' => now()->subMinutes(5), 'delivery_checked_at' => null]);

        $this->fakeProvider('failed');

        $this->withHeader('X-Delivery-Token', self::TOKEN)
            ->postJson('/api/v1/internal/deliveries/flush')
            ->assertOk()
            ->assertJsonPath('rechecked.failed', 1);

        $row = DB::table('patient_registration_intents')->where('phone', '+201001234567')->first();

        $this->assertSame('failed', (string) $row->delivery_status);
        $this->assertSame('not_on_whatsapp', (string) $row->failure_reason);
    }

    public function test_a_fresh_message_is_not_asked_about_again(): void
    {
        $this->fakeProvider('sent');
        $this->register();

        $this->withHeader('X-Delivery-Token', self::TOKEN)
            ->postJson('/api/v1/internal/deliveries/flush')
            ->assertOk();

        $this->fakeProvider('failed');

        $this->withHeader('X-Delivery-Token', self::TOKEN)
            ->postJson('/api/v1/internal/deliveries/flush')
            ->assertOk()
            ->assertJsonPath('rechecked.checked', 0);

        $this->assertSame(
            'sent',
            (string) DB::table('patient_registration_intents')->where('phone', '+201001234567')->value('delivery_status')
        );
    }

    public function test_polling_the_delivery_id_gets_the_providers_latest_word(): void
    {
        $this->fakeProvider('sent');

        $deliveryId = (string) $this->register()->json('delivery_id');

        $this->withHeader('X-Delivery-Token', self::TOKEN)
            ->postJson('/api/v1/internal/deliveries/flush')
            ->assertOk();

        DB::table('patient_registration_intents')
            ->where('id', $deliveryId)
            ->update(['created_at' => now()->subMinutes(5), 'delivery_checked_at' => null]);

        $this->fakeProvider('failed');

        $this->getJson('/api/v1/auth/patient/delivery-status?delivery_id='.$deliveryId)
            ->assertOk()
            ->assertJsonPath('delivery', 'failed');
    }

    private function register(): TestResponse
    {
        return $this->postJson('/api/v1/auth/patient/register', [
            'name' => 'منى فؤاد',
            'phone' => '01001234567',
            'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD,
        ])->assertAccepted();
    }

    /**
     * The provider accepts the message, and answers about it with whatever the test
     * has set at that moment. The fake is installed once: a second `Http::fake` would
     * be queued behind the first, so the test moves the answer instead of re-faking.
     */
    private function fakeProvider(string $status): void
    {
        if ($this->providerState === null) {
            $this->providerState = ['status' => $status];

            Http::fake([
                '*/v1/otp/deliver' => Http::response(['data' => ['message_id' => 'msg-1']], 200),
                '*/v1/otp/status/*' => function () {
                    $current = (string) ($this->providerState['status'] ?? 'sent');

                    return Http::response([
                        'data' => [
                            'status' => $current,
                            'error' => $current === 'failed' ? ['code' => 'not_on_whatsapp'] : null,
                        ],
                    ], 200);
                },
            ]);

            return;
        }

        $this->providerState['status'] = $status;
    }
}
