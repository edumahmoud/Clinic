<?php

declare(strict_types=1);

namespace App\Payments\Gateway;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;

/**
 * The sandbox driver: the whole path, with no provider and no keys.
 *
 * It is not a mock. It produces a real intent, a real checkout link, a really signed
 * callback and a really verified signature; only the money is imaginary, and the link
 * goes to a host that does not exist. That is what lets CI prove settlement, duplicate
 * callbacks, a wrong signature and a wrong amount without an account anywhere.
 *
 * A callback is signed with HMAC-SHA256 over the raw body, in the `X-Test-Signature`
 * header, with the shared secret from configuration.
 */
final class TestGateway implements PaymentGateway
{
    public function name(): string
    {
        return 'test';
    }

    public function start(PaymentIntent $intent): GatewayCheckout
    {
        $base = (string) Config::get('payments.drivers.test.checkout_url', 'https://sandbox.invalid/checkout');

        return new GatewayCheckout(
            externalReference: 'test-'.$intent->reference,
            checkoutUrl: rtrim($base, '/').'/'.$intent->reference,
            raw: [
                'reference' => $intent->reference,
                'amount_minor' => $intent->amountMinor,
                'currency' => $intent->currency,
            ],
        );
    }

    public function parseWebhook(Request $request): GatewayEvent
    {
        $body = $request->getContent();
        $signature = (string) $request->header('X-Test-Signature', '');

        if ($signature === '') {
            throw new WebhookRejected('signature_missing');
        }

        $expected = hash_hmac('sha256', $body, $this->secret());

        if (hash_equals($expected, $signature) === false) {
            throw new WebhookRejected('signature_invalid');
        }

        $payload = json_decode($body, true);

        if (! is_array($payload)) {
            throw new WebhookRejected('body_not_json');
        }

        $kind = (string) ($payload['kind'] ?? '');
        $eventId = (string) ($payload['event_id'] ?? '');

        if ($eventId === '' || ! in_array($kind, [
            GatewayEvent::PAYMENT_SUCCEEDED,
            GatewayEvent::PAYMENT_FAILED,
            GatewayEvent::REFUND_SUCCEEDED,
        ], true)) {
            throw new WebhookRejected('body_unusable');
        }

        $reference = $payload['reference'] ?? null;

        return new GatewayEvent(
            eventId: $eventId,
            kind: $kind,
            reference: is_string($reference) && $reference !== '' ? $reference : null,
            externalReference: is_string($payload['external_reference'] ?? null) ? (string) $payload['external_reference'] : null,
            amountMinor: (int) ($payload['amount_minor'] ?? 0),
            currency: strtoupper((string) ($payload['currency'] ?? '')),
            transactionId: is_string($payload['transaction_id'] ?? null) ? (string) $payload['transaction_id'] : $eventId,
            raw: $payload,
        );
    }

    public function refund(string $externalTransactionId, int $amountMinor, string $currency): bool
    {
        return $externalTransactionId !== '' && $amountMinor > 0;
    }

    private function secret(): string
    {
        return (string) Config::get('payments.drivers.test.secret', 'clinicflow-test-gateway');
    }
}
