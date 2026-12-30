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
        $delivered = 0;

        foreach ($tokens as $token) {
            try {
                $this->sender->send((string) $token, $message['title'], $message['body'], $message['data']);
                $delivered++;
            } catch (\Throwable $error) {
                // A token Firebase no longer knows is a phone that was wiped or an app
                // that was reinstalled: it will never work again, and keeping it would
                // fail every message this person is ever sent. The others still count.
                if ($error->getMessage() === 'fcm_404') {
                    DB::table('device_tokens')->where('token', (string) $token)->delete();
                }

                $failure ??= $error;
            }
        }

        // The row is the answer to "did it reach a phone", so one phone is enough:
        // a second installation that no longer exists does not make the message lost.
        // With none delivered, the first failure is what the row records.
        if ($delivered === 0) {
            throw $this->undelivered($failure);
        }
    }

    /**
     * What the row records when no phone took the message: the first refusal, or a
     * plain one when there was nothing to refuse.
     */
    private function undelivered(?\Throwable $failure): \Throwable
    {
        return $failure ?? new \RuntimeException('fcm_undelivered');
    }
}
