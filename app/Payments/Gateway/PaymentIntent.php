<?php

declare(strict_types=1);

namespace App\Payments\Gateway;

/**
 * What we are asking the provider to collect, in the provider's own terms.
 *
 * The reference is ours and travels with the payment as the provider's
 * special_reference, so a callback can always be matched back to one intent even if
 * the provider's order id is unknown.
 */
final readonly class PaymentIntent
{
    public function __construct(
        public string $reference,
        public int $amountMinor,
        public string $currency,
        public string $description,
        public string $notificationUrl,
        public string $redirectionUrl,
        public ?string $patientFirstName = null,
        public ?string $patientLastName = null,
        public ?string $patientPhone = null,
        public ?string $patientEmail = null,
    ) {}
}
