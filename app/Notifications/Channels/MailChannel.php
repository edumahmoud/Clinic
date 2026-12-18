<?php

declare(strict_types=1);

namespace App\Notifications\Channels;

use Illuminate\Mail\Message;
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

        Mail::raw($this->body($eventType, $payload), static function (Message $message) use ($email, $eventType): void {
            $message->to($email)->subject('ClinicFlow: '.$eventType);
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function body(string $eventType, array $payload): string
    {
        $lines = [$eventType];

        foreach ($payload as $key => $value) {
            if (is_scalar($value)) {
                $lines[] = $key.': '.$value;
            }
        }

        return implode(PHP_EOL, $lines);
    }
}
