<?php

declare(strict_types=1);

namespace App\Notifications\Channels;

use Illuminate\Mail\Mailable;

/**
 * The email one notification becomes.
 *
 * A Mailable rather than a raw string, because it is what `Mail::fake()` can assert on
 * and what a real mailer can queue, retry and log like any other message.
 */
final class NotificationMail extends Mailable
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        private readonly string $eventType,
        private readonly array $payload,
    ) {}

    public function build(): static
    {
        $lines = [$this->eventType];

        foreach ($this->payload as $key => $value) {
            if (is_scalar($value)) {
                $lines[] = $key.': '.$value;
            }
        }

        // The subject is the event and nothing else: the platform's own name is
        // not the centre's, and a patient reading the subject line is reading
        // about their own clinic.
        return $this->subject($this->eventType)
            ->html('<p>'.implode('<br>', array_map(
                static fn (string $line): string => e($line),
                $lines,
            )).'</p>');
    }
}
