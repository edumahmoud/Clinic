<?php

declare(strict_types=1);

namespace App\Notifications\Types;

/** A type the system sends on its own, when the event it names commits. */
interface TriggeredByEvent
{
    public function eventType(): string;
}
