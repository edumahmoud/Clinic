<?php

declare(strict_types=1);

namespace App\Payments\Gateway;

use RuntimeException;

/**
 * A callback that could not be trusted, with the reason and the status to answer with.
 */
final class WebhookRejected extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly int $status = 400)
    {
        parent::__construct($reason);
    }
}
