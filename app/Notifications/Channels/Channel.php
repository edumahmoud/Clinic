<?php

declare(strict_types=1);

namespace App\Notifications\Channels;

/**
 * A way a notification reaches a person, other than the in-app row.
 *
 * A channel is handed the event and the user id and either sends or throws; the
 * dispatcher records the outcome, so a channel never has to know about retries.
 */
interface Channel
{
    public function name(): string;

    /**
     * @param  array<string, mixed>  $payload
     */
    public function send(string $userId, string $eventType, array $payload): void;
}
