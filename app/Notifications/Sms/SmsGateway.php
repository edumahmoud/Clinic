<?php

declare(strict_types=1);

namespace App\Notifications\Sms;

/** The one thing the application needs from an SMS provider. */
interface SmsGateway
{
    public function send(string $phone, string $message): void;
}
