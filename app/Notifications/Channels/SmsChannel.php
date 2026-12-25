<?php

declare(strict_types=1);

namespace App\Notifications\Channels;

use App\Notifications\Sms\SmsGateway;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * SMS, through whichever gateway the configuration names.
 *
 * The default gateway writes to the log, which needs no credentials and is what a test
 * run or a clinic without a provider contract should get.
 */
final class SmsChannel implements Channel
{
    public function __construct(private readonly SmsGateway $gateway) {}

    public function name(): string
    {
        return 'sms';
    }

    public function send(string $userId, string $eventType, array $payload): void
    {
        $phone = DB::table('users')->where('id', $userId)->value('phone');

        if (! is_string($phone) || $phone === '') {
            throw new RuntimeException('recipient_has_no_phone');
        }

        // A number that said STOP said it for good: nothing is sent to it again until a
        // person puts it back, whatever the message is about.
        if (DB::table('sms_opt_outs')->where('phone', $phone)->exists()) {
            throw new ChannelSkipped('sms_opted_out');
        }

        $this->gateway->send($phone, $eventType);
    }
}
