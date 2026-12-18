<?php

declare(strict_types=1);

namespace App\Payments\Gateway;

/**
 * A verified callback, in our words rather than the provider's.
 *
 * `eventId` is the provider's own identifier for this transaction. It is what makes a
 * repeated callback harmless: the second one carries the same id.
 */
final readonly class GatewayEvent
{
    public const PAYMENT_SUCCEEDED = 'payment_succeeded';

    public const PAYMENT_FAILED = 'payment_failed';

    public const REFUND_SUCCEEDED = 'refund_succeeded';

    /**
     * @param  array<string, mixed>  $raw
     */
    public function __construct(
        public string $eventId,
        public string $kind,
        public ?string $reference,
        public ?string $externalReference,
        public int $amountMinor,
        public string $currency,
        public ?string $transactionId,
        public array $raw = [],
    ) {}
}
