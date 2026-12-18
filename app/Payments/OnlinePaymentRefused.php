<?php

declare(strict_types=1);

namespace App\Payments;

use RuntimeException;

/**
 * An online payment step that cannot go ahead, with the reason and the status to answer
 * with. The reason is a stable string, not a sentence, so a client can act on it.
 */
final class OnlinePaymentRefused extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly int $status = 409)
    {
        parent::__construct($reason);
    }
}
