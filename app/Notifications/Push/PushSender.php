<?php

declare(strict_types=1);

namespace App\Notifications\Push;

/**
 * One push to one device.
 *
 * The sender knows how to reach the provider and nothing about who the person is: the
 * channel above it decides what is said and to whom, so a second provider is one class
 * and one binding away.
 */
interface PushSender
{
    /**
     * @param  array<string, string>  $data  What the app reads to open the right screen.
     */
    public function send(string $token, string $title, string $body, array $data = []): void;
}
