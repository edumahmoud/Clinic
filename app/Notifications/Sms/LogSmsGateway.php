<?php

declare(strict_types=1);

namespace App\Notifications\Sms;

use Illuminate\Support\Facades\Log;

/**
 * The gateway that needs no contract: it writes the message to the log.
 *
 * It exists so the SMS path is exercised end to end without credentials, and so a
 * deployment can switch SMS on before choosing a provider.
 */
final class LogSmsGateway implements SmsGateway
{
    public function send(string $phone, string $message): void
    {
        Log::info('sms', ['phone' => $phone, 'message' => $message]);
    }
}
