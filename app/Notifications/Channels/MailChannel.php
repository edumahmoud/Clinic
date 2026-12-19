<?php

declare(strict_types=1);

namespace App\Notifications\Channels;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use RuntimeException;

/**
 * Email, through the configured mailer.
 *
 * The body is built from the event type and the event's own payload, so a notification
 * says what happened. A recipient without an address is a refusal the dispatcher records.
 */
final class MailChannel implements Channel
{
    public function name(): string
    {
        return 'email';
    }

    public function send(string $userId, string $eventType, array $payload): void
    {
        $email = DB::table('users')->where('id', $userId)->value('email');

        if (! is_string($email) || $email === '') {
            throw new RuntimeException('recipient_has_no_email');
        }

        Mail::to($email)->send(new NotificationMail($eventType, $payload));
    }
}
