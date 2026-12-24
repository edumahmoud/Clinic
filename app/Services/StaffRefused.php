<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/**
 * A staff change the authorization matrix forbids. The reason code is what the
 * client branches on, and the status keeps the distinction between "you may not"
 * (403) and "the provider would be left without an administrator" (409).
 */
final class StaffRefused extends RuntimeException
{
    public function __construct(
        public readonly string $reason,
        public readonly int $status,
        public readonly ?string $sentence = null,
    ) {
        parent::__construct($reason);
    }
}
