<?php

declare(strict_types=1);

namespace App\Medical;

use RuntimeException;

/**
 * A clinical-record action the rules forbid. The reason code is what the client
 * branches on; the status separates "you may not" from "it is not there" and
 * "it already exists".
 */
final class MedicalRefused extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly int $status)
    {
        parent::__construct($reason);
    }
}
