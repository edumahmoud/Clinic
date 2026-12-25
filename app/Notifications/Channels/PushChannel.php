<?php

declare(strict_types=1);

namespace App\Notifications\Channels;

use App\Notifications\Push\PushMessage;
use App\Notifications\Push\PushSender;
use App\Notifications\PushPreference;
use Illuminate\Support\Facades\DB;

/**
 * The notification on the phone itself, when the app is closed.
 *
 * Every device the person is signed in on gets it: a patient who replaced their phone
 * still has the old token in the table until it fails, and the phone in their hand must
 * not be the one that misses the message. A token Firebase rejects is recorded as a
 * failed delivery against that token's send, not against the others.
 */
final class PushChannel implements Channel
{
    public function __construct(
        private readonly PushSender $sender,
        private readonly PushPreference $preferences,
    ) {}

    public function name(): string
    {
        return 'push';
    }

    public function send(string $userId, string $eventType, array $payload): void
    {
        if (! $this->preferences->wants($userId, $eventType)) {
            throw new ChannelSkipped('push_off');
        }

        $message = PushMessage::for($eventType, $payload);

        if ($message === null) {
            throw new ChannelSkipped('nothing_to_say');
        }

        $tokens = DB::table('device_tokens')
            ->where('user_id', $userId)
            ->orderByDesc('last_seen_at')
            ->pluck('token')
            ->all();

        if ($tokens === []) {
            throw new ChannelSkipped('no_device_tokens');
        }

        $failure = null;

        foreach ($tokens as $token) {
            try {
                $this->sender->send((string) $token, $message['title'], $message['body'], $message['data']);
            } catch (\Throwable $error) {
                // One dead token does not stop the phone that still works.
                $failure ??= $error;
            }
        }

        if ($failure !== null) {
            throw $failure;
        }
    }
}
