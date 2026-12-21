<?php

declare(strict_types=1);

namespace App\Patient;

use RuntimeException;

/**
 * A refusal from the patient's own record.
 *
 * The reason is the message key the screen shows, so a form can say "that number is
 * another account's" instead of "invalid input".
 */
final class PatientContactRefused extends RuntimeException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct($reason);
    }
}
