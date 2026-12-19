<?php

declare(strict_types=1);

namespace App\Auth;

use RuntimeException;

/**
 * A refusal from the patient sign-in path.
 *
 * Carries the reason the client is told, the status it is told with, and - when the
 * refusal is a rate limit - how long to wait, so the answer is a 429 with a
 * Retry-After rather than a mystery.
 */
final class PatientLoginRefused extends RuntimeException
{
    public function __construct(
        public readonly string $reason,
        public readonly int $status = 422,
        public readonly ?int $retryAfter = null,
    ) {
        parent::__construct($reason);
    }
}
