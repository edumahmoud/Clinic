<?php

declare(strict_types=1);

namespace App\Payments\Gateway;

use Illuminate\Http\Request;

/**
 * One payment provider, behind one interface.
 *
 * The application never talks to a provider directly: it asks a gateway to start a
 * payment, hands the patient the checkout link, and lets the provider call back. A
 * second provider is a second implementation of this interface and one line of
 * configuration.
 */
interface PaymentGateway
{
    /** The driver name, as it appears in configuration and in the ledger's `method`. */
    public function name(): string;

    /** Start a payment and return where the patient goes to complete it. */
    public function start(PaymentIntent $intent): GatewayCheckout;

    /**
     * Verify a callback and describe what happened in our own terms.
     *
     * @throws WebhookRejected when the signature is missing, wrong, or the body is unusable
     */
    public function parseWebhook(Request $request): GatewayEvent;

    /**
     * Ask the provider to give money back for a settled transaction.
     *
     * Returns whether the provider accepted the request; the ledger entry is written by
     * the caller, because the ledger is ours and the provider is not its source of truth.
     */
    public function refund(string $externalTransactionId, int $amountMinor, string $currency): bool;
}
