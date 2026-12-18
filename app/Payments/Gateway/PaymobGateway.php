<?php

declare(strict_types=1);

namespace App\Payments\Gateway;

use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use RuntimeException;

/**
 * Paymob, through the Intention API and the unified checkout page.
 *
 * Start: `POST /v1/intention/` with the secret key as a token. The answer carries the
 * order id, the intention id and a client secret; the patient is sent to
 * `{checkout_url}/?publicKey=...&clientSecret=...`.
 *
 * Callback: the transaction callback carries the transaction object and, in the query
 * string, an `hmac` over twenty named fields in a fixed order, hashed with SHA-512 and
 * the account's HMAC secret. That order is documented, and it is why the field list
 * below is written out rather than looped over: a set built from the payload would be a
 * signature check that agrees with itself.
 *
 * Live use needs the owner's keys (PAYMOB_SECRET_KEY, PAYMOB_PUBLIC_KEY,
 * PAYMOB_INTEGRATION_ID, PAYMOB_HMAC_SECRET) and the G-01 gate open. Without them the
 * driver refuses rather than pretending.
 */
final class PaymobGateway implements PaymentGateway
{
    public function __construct(private readonly HttpFactory $http) {}

    public function name(): string
    {
        return 'paymob';
    }

    public function start(PaymentIntent $intent): GatewayCheckout
    {
        $secret = $this->requireSetting('secret_key');
        $integrationId = $this->requireSetting('integration_id');

        $response = $this->http
            ->withHeaders(['Authorization' => 'Token '.$secret])
            ->acceptJson()
            ->asJson()
            ->timeout(20)
            ->post($this->baseUrl().'/v1/intention/', [
                'amount' => $intent->amountMinor,
                'currency' => $intent->currency,
                'payment_methods' => [(int) $integrationId],
                'items' => [[
                    'name' => $intent->description,
                    'amount' => $intent->amountMinor,
                    'description' => $intent->description,
                    'quantity' => 1,
                ]],
                'billing_data' => [
                    'first_name' => $intent->patientFirstName ?? 'Patient',
                    'last_name' => $intent->patientLastName ?? 'Patient',
                    'phone_number' => $intent->patientPhone ?? '',
                    'email' => $intent->patientEmail ?? '',
                ],
                'special_reference' => $intent->reference,
                'notification_url' => $intent->notificationUrl,
                'redirection_url' => $intent->redirectionUrl,
            ]);

        if ($response->failed()) {
            throw new RuntimeException('paymob_intention_failed: '.$response->status());
        }

        /** @var array<string, mixed> $body */
        $body = (array) $response->json();

        $clientSecret = $body['client_secret'] ?? null;
        $publicKey = $this->requireSetting('public_key');

        if (! is_string($clientSecret) || $clientSecret === '') {
            throw new RuntimeException('paymob_intention_without_client_secret');
        }

        // The order id is what the transaction callback carries; the intention id is a
        // fallback for accounts whose callback omits the order.
        $externalReference = $body['intention_order_id'] ?? $body['order_id'] ?? $body['id'] ?? null;

        if (! is_string($externalReference) && ! is_int($externalReference)) {
            throw new RuntimeException('paymob_intention_without_reference');
        }

        return new GatewayCheckout(
            externalReference: (string) $externalReference,
            checkoutUrl: rtrim((string) Config::get('payments.drivers.paymob.checkout_url'), '/')
                .'/?publicKey='.rawurlencode($publicKey)
                .'&clientSecret='.rawurlencode($clientSecret),
            raw: $body,
        );
    }

    public function parseWebhook(Request $request): GatewayEvent
    {
        $payload = $request->json()->all();

        /** @var array<string, mixed> $transaction */
        $transaction = is_array($payload['obj'] ?? null) ? $payload['obj'] : [];

        if ($transaction === []) {
            throw new WebhookRejected('body_unusable');
        }

        $received = (string) $request->query('hmac', '');

        if ($received === '') {
            throw new WebhookRejected('signature_missing');
        }

        $expected = hash_hmac('sha512', $this->hmacString($transaction), $this->requireSetting('hmac_secret'));

        if (hash_equals($expected, $received) === false) {
            throw new WebhookRejected('signature_invalid');
        }

        $isSuccess = filter_var($transaction['success'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $isRefunded = filter_var($transaction['is_refunded'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $isVoided = filter_var($transaction['is_voided'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $pending = filter_var($transaction['pending'] ?? false, FILTER_VALIDATE_BOOLEAN);

        // A pending or voided transaction has not settled: it is reported as a failure so
        // nothing reaches the ledger, and the patient simply owes the money still.
        $kind = match (true) {
            $isSuccess && $isRefunded => GatewayEvent::REFUND_SUCCEEDED,
            $isSuccess && ! $pending && ! $isVoided => GatewayEvent::PAYMENT_SUCCEEDED,
            default => GatewayEvent::PAYMENT_FAILED,
        };

        $order = is_array($transaction['order'] ?? null) ? $transaction['order'] : [];
        $specialReference = $order['special_reference'] ?? null;
        $transactionId = $transaction['id'] ?? null;

        return new GatewayEvent(
            eventId: (string) ($transactionId ?? ''),
            kind: $kind,
            reference: is_string($specialReference) && $specialReference !== '' ? $specialReference : null,
            externalReference: isset($order['id']) && is_scalar($order['id']) ? (string) $order['id'] : null,
            amountMinor: (int) ($transaction['amount_cents'] ?? 0),
            currency: strtoupper((string) ($transaction['currency'] ?? '')),
            transactionId: isset($transactionId) && is_scalar($transactionId) ? (string) $transactionId : null,
            raw: $payload,
        );
    }

    public function refund(string $externalTransactionId, int $amountMinor, string $currency): bool
    {
        $secret = $this->requireSetting('secret_key');

        $response = $this->http
            ->withHeaders(['Authorization' => 'Token '.$secret])
            ->acceptJson()
            ->asJson()
            ->timeout(20)
            ->post($this->baseUrl().'/api/acceptance/void_refund/refund', [
                'transaction_id' => $externalTransactionId,
                'amount_cents' => $amountMinor,
            ]);

        if ($response->failed()) {
            return false;
        }

        /** @var array<string, mixed> $body */
        $body = (array) $response->json();

        return filter_var($body['success'] ?? false, FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * The documented HMAC string for a transaction callback, in the documented order.
     *
     * @param  array<string, mixed>  $transaction
     */
    private function hmacString(array $transaction): string
    {
        $order = is_array($transaction['order'] ?? null) ? $transaction['order'] : [];
        $sourceData = is_array($transaction['source_data'] ?? null) ? $transaction['source_data'] : [];
        $owner = $transaction['owner'] ?? null;

        return implode('', [
            $this->scalar($transaction['amount_cents'] ?? null),
            $this->scalar($transaction['created_at'] ?? null),
            $this->scalar($transaction['currency'] ?? null),
            $this->scalar($transaction['error_occured'] ?? null),
            $this->scalar($transaction['has_parent_transaction'] ?? null),
            $this->scalar($transaction['id'] ?? null),
            $this->scalar($transaction['integration_id'] ?? null),
            $this->scalar($transaction['is_3d_secure'] ?? null),
            $this->scalar($transaction['is_auth'] ?? null),
            $this->scalar($transaction['is_capture'] ?? null),
            $this->scalar($transaction['is_refunded'] ?? null),
            $this->scalar($transaction['is_standalone_payment'] ?? null),
            $this->scalar($transaction['is_voided'] ?? null),
            $this->scalar($order['id'] ?? null),
            $this->scalar($owner),
            $this->scalar($transaction['pending'] ?? null),
            $this->scalar($sourceData['pan'] ?? null),
            $this->scalar($sourceData['sub_type'] ?? null),
            $this->scalar($sourceData['type'] ?? null),
            $this->scalar($transaction['success'] ?? null),
        ]);
    }

    /**
     * Paymob concatenates the values as they appear in the callback: `true`/`false` for
     * booleans, the digits for numbers, the empty string for a missing field.
     */
    private function scalar(mixed $value): string
    {
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        if ($value === null) {
            return '';
        }

        return is_scalar($value) ? (string) $value : '';
    }

    private function baseUrl(): string
    {
        return rtrim((string) Config::get('payments.drivers.paymob.base_url', 'https://accept.paymob.com'), '/');
    }

    private function requireSetting(string $key): string
    {
        $value = Config::get('payments.drivers.paymob.'.$key);
        $setting = is_scalar($value) ? (string) $value : '';

        if ($setting === '') {
            throw new RuntimeException('paymob_'.$key.'_missing');
        }

        return $setting;
    }
}
