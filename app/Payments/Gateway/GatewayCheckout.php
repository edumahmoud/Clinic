<?php

declare(strict_types=1);

namespace App\Payments\Gateway;

/**
 * Where the patient goes, and what the provider calls this payment.
 */
final readonly class GatewayCheckout
{
    /**
     * @param  array<string, mixed>  $raw  the provider's response, kept for support
     */
    public function __construct(
        public string $externalReference,
        public string $checkoutUrl,
        public array $raw = [],
    ) {}
}
