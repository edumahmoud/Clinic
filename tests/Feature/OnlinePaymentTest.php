<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Booking\AppointmentHistory;
use App\Booking\BookingService;
use App\Booking\HoldExpiry;
use App\Models\User;
use App\Payments\Gateway\GatewayCheckout;
use App\Payments\Gateway\GatewayEvent;
use App\Payments\Gateway\PaymentGateway;
use App\Payments\Gateway\PaymentIntent;
use App\Payments\Gateway\WebhookRejected;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * Online collection over the sandbox gateway.
 *
 * The driver under test is the real one: it signs its callbacks with a shared secret and
 * this test computes the same signature, so the verification path is exercised rather
 * than bypassed. What is checked is the money: a signed success settles the obligation
 * through the ledger, a repeat of the same callback settles it once, a wrong signature or
 * a wrong amount moves nothing, a failure leaves the debt standing, and a refund goes back
 * out through the gateway before it is recorded.
 */
final class OnlinePaymentTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_the_online_routes_are_closed_while_the_gate_is_closed(): void
    {
        $context = $this->context();
        $this->actingAsMember($context);

        $this->postJson($this->startUrl($context), [])->assertStatus(503);
    }

    public function test_starting_a_payment_returns_a_checkout_link_for_what_is_owed(): void
    {
        $context = $this->context();
        $this->actingAsMember($context);
        $this->openTheGate();

        $response = $this->postJson($this->startUrl($context))->assertCreated();

        $response->assertJsonPath('amount_minor', 25000);
        $response->assertJsonPath('currency', 'EGP');
        $response->assertJsonPath('gateway', 'test');
        $this->assertStringContainsString('/checkout/', (string) $response->json('checkout_url'));

        $intent = (array) DB::table('online_payment_intents')->where('obligation_id', $context['obligation'])->first();

        $this->assertSame('started', $intent['status']);
        $this->assertSame(25000, (int) $intent['amount_minor']);
        $this->assertSame((string) $response->json('reference'), $intent['reference']);
    }

    public function test_a_signed_success_callback_settles_the_obligation(): void
    {
        $context = $this->context();
        $this->actingAsMember($context);
        $this->openTheGate();
        $reference = (string) $this->postJson($this->startUrl($context))->assertCreated()->json('reference');

        $this->postWebhook($this->paymentCallback($reference, 'evt-1'))->assertOk()->assertJsonPath('status', 'applied');

        $this->assertSame('paid', $this->obligationState($context));

        $entry = (array) DB::table('payment_transactions')->where('obligation_id', $context['obligation'])->first();

        $this->assertSame('payment', $entry['type']);
        $this->assertSame('test', $entry['method']);
        $this->assertSame(25000, (int) $entry['amount_minor']);
        $this->assertNull($entry['actor_user_id']);

        $intent = (array) DB::table('online_payment_intents')->where('obligation_id', $context['obligation'])->first();

        $this->assertSame('succeeded', $intent['status']);
        $this->assertSame('txn-1', $intent['external_transaction_id']);
    }

    public function test_the_same_callback_twice_settles_once(): void
    {
        $context = $this->context();
        $this->actingAsMember($context);
        $this->openTheGate();
        $reference = (string) $this->postJson($this->startUrl($context))->assertCreated()->json('reference');

        $callback = $this->paymentCallback($reference, 'evt-1');

        $this->postWebhook($callback)->assertOk()->assertJsonPath('status', 'applied');
        $this->postWebhook($callback)->assertOk()->assertJsonPath('status', 'duplicate');

        $this->assertSame(1, DB::table('payment_transactions')->where('obligation_id', $context['obligation'])->count());
        $this->assertSame('paid', $this->obligationState($context));
    }

    public function test_a_callback_with_a_wrong_signature_changes_nothing(): void
    {
        $context = $this->context();
        $this->actingAsMember($context);
        $this->openTheGate();
        $reference = (string) $this->postJson($this->startUrl($context))->assertCreated()->json('reference');

        $body = $this->paymentCallback($reference, 'evt-bad');

        $this->postWebhook($body, 'not-the-right-signature')
            ->assertStatus(400)
            ->assertJsonPath('reason', 'signature_invalid');

        $this->assertSame('unpaid', $this->obligationState($context));
        $this->assertSame(0, DB::table('payment_transactions')->count());
        $this->assertSame(0, DB::table('online_payment_webhook_events')->count());
    }

    public function test_a_callback_for_another_amount_is_refused(): void
    {
        $context = $this->context();
        $this->actingAsMember($context);
        $this->openTheGate();
        $reference = (string) $this->postJson($this->startUrl($context))->assertCreated()->json('reference');

        $this->postWebhook($this->paymentCallback($reference, 'evt-amount', 100))
            ->assertOk()
            ->assertJsonPath('status', 'rejected')
            ->assertJsonPath('reason', 'amount_or_currency_mismatch');

        $this->assertSame('unpaid', $this->obligationState($context));
        $this->assertSame(0, DB::table('payment_transactions')->count());
        $this->assertSame(
            'rejected',
            DB::table('online_payment_webhook_events')->where('event_id', 'evt-amount')->value('status')
        );
    }

    public function test_a_failed_payment_leaves_the_obligation_unpaid(): void
    {
        $context = $this->context();
        $this->actingAsMember($context);
        $this->openTheGate();
        $reference = (string) $this->postJson($this->startUrl($context))->assertCreated()->json('reference');

        $this->postWebhook($this->paymentCallback($reference, 'evt-failed', 25000, 'payment_failed'))
            ->assertOk()
            ->assertJsonPath('status', 'applied');

        $this->assertSame('unpaid', $this->obligationState($context));
        $this->assertSame(0, DB::table('payment_transactions')->count());
        $this->assertSame(
            'failed',
            DB::table('online_payment_intents')->where('obligation_id', $context['obligation'])->value('status')
        );
    }

    public function test_a_refund_goes_through_the_gateway_and_is_recorded(): void
    {
        $context = $this->context();
        $this->actingAsMember($context);
        $this->openTheGate();
        $reference = (string) $this->postJson($this->startUrl($context))->assertCreated()->json('reference');

        $this->postWebhook($this->paymentCallback($reference, 'evt-1'))->assertOk();

        $refund = $this->postJson(
            '/api/v1/providers/'.$context['provider'].'/obligations/'.$context['obligation'].'/online-refund',
            ['amount_minor' => 25000],
            ['Idempotency-Key' => 'refund-1'],
        );

        $refund->assertCreated();
        $refund->assertJsonPath('state', 'refunded');
        $refund->assertJsonPath('gateway', 'test');

        $this->assertSame('refunded', $this->obligationState($context));
        $this->assertSame(1, DB::table('payment_transactions')->where('obligation_id', $context['obligation'])->where('type', 'refund')->count());
    }

    public function test_a_callback_for_another_gateway_is_not_accepted(): void
    {
        $context = $this->context();
        $this->actingAsMember($context);
        $this->openTheGate();
        $reference = (string) $this->postJson($this->startUrl($context))->assertCreated()->json('reference');

        $this->postJson('/api/v1/payments/webhook/paymob', $this->paymentCallback($reference, 'evt-1'), [
            'X-Test-Signature' => $this->sign($this->paymentCallback($reference, 'evt-1')),
        ])->assertNotFound();
    }

    public function test_a_paid_online_booking_confirms_the_appointment(): void
    {
        $context = $this->context(waitingForPayment: true);
        $this->actingAsMember($context);
        $this->openTheGate();

        $this->assertSame('awaiting_payment', (string) DB::table('appointments')->where('id', $context['appointment'])->value('status'));

        $reference = (string) $this->postJson($this->startUrl($context))->assertCreated()->json('reference');

        $this->postWebhook($this->paymentCallback($reference, 'evt-confirm'))
            ->assertOk()
            ->assertJsonPath('appointment_confirmed', true);

        $this->assertSame('confirmed', (string) DB::table('appointments')->where('id', $context['appointment'])->value('status'));
        $this->assertSame(
            'confirmed',
            (string) DB::table('appointment_reservations')->where('appointment_id', $context['appointment'])->value('state')
        );
        $this->assertNull(
            DB::table('appointment_reservations')->where('appointment_id', $context['appointment'])->value('expires_at')
        );
        $this->assertSame(
            1,
            DB::table('appointment_status_history')
                ->where('appointment_id', $context['appointment'])
                ->where('reason', 'payment_confirmed')
                ->count()
        );
    }

    public function test_the_sweep_leaves_a_booking_whose_money_arrived_alone(): void
    {
        $context = $this->context(waitingForPayment: true);
        $this->actingAsMember($context);
        $this->openTheGate();
        $reference = (string) $this->postJson($this->startUrl($context))->assertCreated()->json('reference');

        $this->postWebhook($this->paymentCallback($reference, 'evt-paid'))->assertOk();

        // Pretend the sweep runs long after the original ten-minute hold would have died.
        DB::table('appointment_reservations')
            ->where('appointment_id', $context['appointment'])
            ->update(['expires_at' => now()->subHour()]);

        (new HoldExpiry)->releaseExpired();

        $this->assertSame('confirmed', (string) DB::table('appointments')->where('id', $context['appointment'])->value('status'));
        $this->assertSame('paid', $this->obligationState($context));
    }

    public function test_a_payment_that_arrives_after_the_hold_is_flagged_for_review(): void
    {
        $context = $this->context(waitingForPayment: true);
        $this->actingAsMember($context);
        $this->openTheGate();
        $reference = (string) $this->postJson($this->startUrl($context))->assertCreated()->json('reference');

        // The hold dies before the callback lands: the slot went back to the pool.
        DB::table('appointment_reservations')
            ->where('appointment_id', $context['appointment'])
            ->update(['expires_at' => now()->subMinute()]);

        $this->postWebhook($this->paymentCallback($reference, 'evt-late'))
            ->assertOk()
            ->assertJsonPath('appointment_confirmed', false);

        // The money is recorded, the visit is not resurrected, and a human is told.
        $this->assertSame('paid', $this->obligationState($context));
        $this->assertSame('awaiting_payment', (string) DB::table('appointments')->where('id', $context['appointment'])->value('status'));
        $this->assertSame(
            'paid_after_hold_lost',
            DB::table('online_payment_intents')->where('obligation_id', $context['obligation'])->value('review_required_reason')
        );
    }

    public function test_a_refund_without_an_idempotency_key_is_refused(): void
    {
        $context = $this->context();
        $this->actingAsMember($context);
        $this->openTheGate();

        $this->postJson('/api/v1/providers/'.$context['provider'].'/obligations/'.$context['obligation'].'/online-refund', [
            'amount_minor' => 25000,
        ])->assertStatus(422)->assertJsonPath('reason', 'idempotency_key_required');
    }

    public function test_a_refund_larger_than_what_was_paid_never_reaches_the_gateway(): void
    {
        $context = $this->context();
        $this->actingAsMember($context);
        $this->openTheGate();
        $reference = (string) $this->postJson($this->startUrl($context))->assertCreated()->json('reference');
        $this->postWebhook($this->paymentCallback($reference, 'evt-cap'))->assertOk();

        $gateway = $this->countingGateway();
        $this->app->instance(PaymentGateway::class, $gateway);

        $this->postJson(
            '/api/v1/providers/'.$context['provider'].'/obligations/'.$context['obligation'].'/online-refund',
            ['amount_minor' => 50000],
            ['Idempotency-Key' => 'too-much'],
        )->assertStatus(409)->assertJsonPath('reason', 'refund_exceeds_paid');

        $this->assertSame(0, $gateway->refunds, 'the gateway was asked to refund money the ledger never had');
        $this->assertSame('paid', $this->obligationState($context));
    }

    public function test_a_retried_refund_is_answered_from_the_ledger_without_calling_the_gateway_again(): void
    {
        $context = $this->context();
        $this->actingAsMember($context);
        $this->openTheGate();
        $reference = (string) $this->postJson($this->startUrl($context))->assertCreated()->json('reference');
        $this->postWebhook($this->paymentCallback($reference, 'evt-retry'))->assertOk();

        $gateway = $this->countingGateway();
        $this->app->instance(PaymentGateway::class, $gateway);

        $url = '/api/v1/providers/'.$context['provider'].'/obligations/'.$context['obligation'].'/online-refund';

        $this->postJson($url, ['amount_minor' => 25000], ['Idempotency-Key' => 'refund-once'])->assertCreated();
        $second = $this->postJson($url, ['amount_minor' => 25000], ['Idempotency-Key' => 'refund-once']);

        $second->assertOk()->assertJsonPath('replayed', true);
        $this->assertSame(1, $gateway->refunds, 'the retry asked the gateway for a second refund');
        $this->assertSame(
            1,
            DB::table('payment_transactions')->where('obligation_id', $context['obligation'])->where('type', 'refund')->count()
        );
    }

    public function test_a_refund_callback_on_the_same_transaction_is_not_a_duplicate(): void
    {
        $context = $this->context();
        $this->actingAsMember($context);
        $this->openTheGate();
        $reference = (string) $this->postJson($this->startUrl($context))->assertCreated()->json('reference');

        // The payment and the refund of it share the provider's transaction id.
        $this->postWebhook($this->paymentCallback($reference, 'txn-9'))->assertOk()->assertJsonPath('status', 'applied');

        $this->postWebhook($this->paymentCallback($reference, 'txn-9', 25000, 'refund_succeeded'))
            ->assertOk()
            ->assertJsonPath('status', 'applied')
            ->assertJsonPath('state', 'refunded');

        $this->assertSame('refunded', $this->obligationState($context));
        $this->assertSame(
            1,
            DB::table('payment_transactions')->where('obligation_id', $context['obligation'])->where('type', 'refund')->count()
        );
    }

    public function test_a_webhook_that_died_before_finishing_is_applied_by_the_next_delivery(): void
    {
        $context = $this->context();
        $this->actingAsMember($context);
        $this->openTheGate();
        $reference = (string) $this->postJson($this->startUrl($context))->assertCreated()->json('reference');

        $callback = $this->paymentCallback($reference, 'evt-half');

        // A previous attempt wrote its row and then died: the event is on record as
        // received and never applied.
        DB::table('online_payment_webhook_events')->insert([
            'id' => (string) Str::uuid(),
            'gateway' => 'test',
            'event_id' => 'evt-half',
            'kind' => 'payment_succeeded',
            'status' => 'received',
            'amount_minor' => 25000,
            'currency' => 'EGP',
            'payload' => '{}',
            'received_at' => now()->subMinute(),
        ]);

        $this->postWebhook($callback)->assertOk()->assertJsonPath('status', 'applied');

        $this->assertSame('paid', $this->obligationState($context));
        $this->assertSame(1, DB::table('payment_transactions')->where('obligation_id', $context['obligation'])->count());
    }

    public function test_a_second_click_gets_the_live_checkout_instead_of_a_second_intent(): void
    {
        $context = $this->context();
        $this->actingAsMember($context);
        $this->openTheGate();

        $first = $this->postJson($this->startUrl($context))->assertCreated();
        $second = $this->postJson($this->startUrl($context))->assertOk();

        // One obligation, one payable intent: the patient who clicked twice sees the same
        // checkout, and there is no second intent that could settle the same money again.
        $this->assertSame($first->json('reference'), $second->json('reference'));
        $this->assertTrue($second->json('reused'));
        $this->assertSame(1, DB::table('online_payment_intents')->where('obligation_id', $context['obligation'])->count());
    }

    public function test_a_checkout_older_than_the_window_is_expired_and_replaced(): void
    {
        $context = $this->context();
        $this->actingAsMember($context);
        $this->openTheGate();

        $first = $this->postJson($this->startUrl($context))->assertCreated();

        // The patient came back long after the link died.
        DB::table('online_payment_intents')
            ->where('obligation_id', $context['obligation'])
            ->update(['created_at' => now()->subHours(2)]);

        $second = $this->postJson($this->startUrl($context))->assertCreated();

        $this->assertNotSame($first->json('reference'), $second->json('reference'));
        $this->assertSame(
            1,
            DB::table('online_payment_intents')->where('obligation_id', $context['obligation'])->where('status', 'started')->count()
        );
        $this->assertSame(
            1,
            DB::table('online_payment_intents')->where('obligation_id', $context['obligation'])->where('status', 'expired')->count()
        );
    }

    /**
     * A gateway that only counts refund calls, so a test can prove one never happened.
     */
    private function countingGateway(): object
    {
        return new class implements PaymentGateway
        {
            public int $refunds = 0;

            public function name(): string
            {
                return 'test';
            }

            public function start(PaymentIntent $intent): GatewayCheckout
            {
                return new GatewayCheckout('test-'.$intent->reference, 'https://sandbox.invalid/checkout');
            }

            public function parseWebhook(Request $request): GatewayEvent
            {
                throw new WebhookRejected('not_used');
            }

            public function refund(string $externalTransactionId, int $amountMinor, string $currency): bool
            {
                $this->refunds++;

                return true;
            }
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function context(bool $waitingForPayment = false): array
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $service = $this->makeService($provider);
        $doctor = $this->makeDoctorProfile();
        $offering = $this->makeOffering($provider, $branch, $doctor, $service);

        if ($waitingForPayment) {
            DB::table('doctor_service_branches')
                ->where('id', $offering)
                ->update(['collection_policy' => 'online_required']);
        }

        $slot = $this->makeSlot($provider, $branch, $offering, 1, '2027-09-01 09:00:00');
        $patient = $this->makePatient();
        $member = $this->makeUser();

        $booking = (app(BookingService::class))->book($provider, $slot, $patient, $member, (string) Str::uuid(), 'web', AppointmentHistory::PROVIDER);

        $obligation = (string) DB::table('payment_obligations')
            ->where('appointment_id', (string) $booking->appointmentId)
            ->value('id');

        return [
            'provider' => $provider,
            'branch' => $branch,
            'doctor' => $doctor,
            'offering' => $offering,
            'patient' => $patient,
            'member' => $member,
            'obligation' => $obligation,
            'appointment' => (string) $booking->appointmentId,
        ];
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function actingAsMember(array $context): void
    {
        $membershipId = $this->makeMembership($context['provider'], $context['member']);
        $this->makeCapabilityGrant($context['provider'], $membershipId, 'finance');
        $this->makeCapabilityGrant($context['provider'], $membershipId, 'operations');

        $user = User::query()->findOrFail($context['member']);

        $this->withToken((string) $user->createToken('online-payment-test')->plainTextToken);
    }

    /**
     * The owner's decision to collect online, as configuration.
     */
    private function openTheGate(): void
    {
        Config::set('gates.G-01.enabled', true);
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function startUrl(array $context): string
    {
        return '/api/v1/providers/'.$context['provider'].'/obligations/'.$context['obligation'].'/online-payment';
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function obligationState(array $context): string
    {
        return (string) DB::table('payment_obligations')->where('id', $context['obligation'])->value('state');
    }

    /**
     * @return array<string, mixed>
     */
    private function paymentCallback(
        string $reference,
        string $eventId,
        int $amountMinor = 25000,
        string $kind = 'payment_succeeded',
    ): array {
        return [
            'event_id' => $eventId,
            'kind' => $kind,
            'reference' => $reference,
            'external_reference' => 'test-'.$reference,
            'amount_minor' => $amountMinor,
            'currency' => 'EGP',
            'transaction_id' => 'txn-1',
        ];
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private function postWebhook(array $body, ?string $signature = null)
    {
        $json = (string) json_encode($body);

        return $this->call(
            'POST',
            '/api/v1/payments/webhook/test',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT' => 'application/json',
                'HTTP_X_TEST_SIGNATURE' => $signature ?? $this->sign($body),
            ],
            $json,
        );
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private function sign(array $body): string
    {
        return hash_hmac('sha256', (string) json_encode($body), (string) Config::get('payments.drivers.test.secret'));
    }
}
