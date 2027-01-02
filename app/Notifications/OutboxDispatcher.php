<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Notifications\Channels\Channel;
use App\Notifications\Channels\ChannelSkipped;
use App\Notifications\Channels\MailChannel;
use App\Notifications\Channels\PushChannel;
use App\Notifications\Channels\SmsChannel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Turns committed outbox rows into in-app notifications.
 *
 * Idempotent by construction: the (user, event) unique key means dispatching the
 * same row twice inserts nothing the second time, and a row is marked processed in
 * the same transaction that delivered it.
 *
 * A row that cannot be delivered does not stop the batch and does not retry
 * forever: it records why, waits a growing delay before the next attempt, and after
 * the last attempt is quarantined with `failed_at`, which takes it out of the
 * pending scan until someone looks at it.
 */
final class OutboxDispatcher
{
    /** Attempts after which an event is quarantined rather than retried. */
    public const MAX_ATTEMPTS = 5;

    /** The first retry delay, doubled on every attempt, capped at one hour. */
    private const BASE_DELAY_SECONDS = 60;

    private const MAX_DELAY_SECONDS = 3600;

    /**
     * @return array{examined: int, delivered: int, skipped: int, failed: int, quarantined: int}
     */
    public function dispatch(int $limit = 200): array
    {
        $counts = ['examined' => 0, 'delivered' => 0, 'skipped' => 0, 'failed' => 0, 'quarantined' => 0];

        $ids = DB::table('outbox_events')
            ->whereNull('processed_at')
            ->whereNull('failed_at')
            ->where('available_at', '<=', now())
            ->orderBy('occurred_at')
            ->limit($limit)
            ->pluck('id')
            ->all();

        foreach ($ids as $id) {
            $counts['examined']++;

            try {
                $outcome = $this->deliver($id);
            } catch (Throwable $failure) {
                $counts[$this->recordFailure($id, $failure) === 'quarantined' ? 'quarantined' : 'failed']++;

                continue;
            }

            $counts[$outcome]++;

            if ($outcome === 'delivered') {
                // After the commit, so a channel failure cannot undo the in-app row.
                $this->flushChannels($id);
            }
        }

        return $counts;
    }

    /**
     * Deliver one event, or report that it was already taken.
     */
    private function deliver(string $id): string
    {
        return DB::transaction(function () use ($id): string {
            $event = DB::table('outbox_events')
                ->where('id', $id)
                ->whereNull('processed_at')
                ->whereNull('failed_at')
                ->lockForUpdate()
                ->first();

            if ($event === null) {
                return 'skipped';
            }

            /** @var array<string, mixed> $row */
            $row = (array) $event;

            /** @var array<int, string> $recipients */
            $recipients = json_decode((string) $row['recipients'], true, 512, JSON_THROW_ON_ERROR);

            $now = now();
            $written = 0;

            foreach ($recipients as $userId) {
                // insertOrIgnore is for the same event arriving twice, not for a
                // recipient id that could never be a user: that is a defect in the
                // event, and it must fail loudly rather than deliver to nobody.
                if (Str::isUuid($userId) === false) {
                    throw new \RuntimeException('outbox event has a recipient id that is not a user id');
                }

                $written += DB::table('notifications')->insertOrIgnore([
                    'id' => (string) Str::uuid(),
                    'user_id' => $userId,
                    'provider_id' => $row['provider_id'],
                    'outbox_event_id' => (string) $row['id'],
                    'event_type' => (string) $row['event_type'],
                    'payload' => $row['payload'],
                    'created_at' => $now,
                ]);
            }

            // The event can name a recipient a channel must not reach: a patient who did
            // the thing himself gets the in-app row and no push. The row is still
            // written, so the record and the bell stay whole.
            /** @var array<int, string> $pushExcluded */
            $pushExcluded = json_decode((string) $row['payload'], true)['push_excluded'] ?? [];

            // Email and SMS are queued here and sent after the commit: a channel that
            // fails must not roll back the in-app notification the clinic already sees.
            foreach ($recipients as $userId) {
                foreach ($this->enabledChannels() as $channel) {
                    if ($channel === 'push' && in_array($userId, $pushExcluded, true)) {
                        continue;
                    }

                    DB::table('notification_deliveries')->insertOrIgnore([
                        'id' => (string) Str::uuid(),
                        'provider_id' => $row['provider_id'],
                        'outbox_event_id' => (string) $row['id'],
                        'user_id' => $userId,
                        'channel' => $channel,
                        'status' => 'pending',
                        'attempts' => 0,
                        'created_at' => $now,
                    ]);
                }
            }

            DB::table('outbox_events')
                ->where('id', $id)
                ->update([
                    'processed_at' => $now,
                    'attempts' => (int) $row['attempts'] + 1,
                    'last_error' => null,
                ]);

            return $written > 0 ? 'delivered' : 'skipped';
        });
    }

    /**
     * Deliver one event now, and never throw.
     *
     * This is what a deployment without a scheduler needs: the request that wrote the
     * event drains it as soon as its transaction commits, so an in-app notification
     * appears in the same breath as the change that caused it. A failure here is not
     * the caller's failure - the row stays unprocessed and the scheduled sweep, when
     * one exists, tries again.
     */
    public function dispatchOne(string $eventId): string
    {
        try {
            $outcome = $this->deliver($eventId);
        } catch (Throwable $failure) {
            return $this->recordFailure($eventId, $failure);
        }

        if ($outcome === 'delivered') {
            $this->flushChannels($eventId);
        }

        return $outcome;
    }

    /**
     * Send the queued email and SMS for one event, recording each outcome.
     *
     * Safe to run twice, and safe to run at the same time as itself: each row is claimed
     * inside its own transaction before anything is sent, so a request that flushes the
     * event it just wrote and the scheduled sweep that reaches it a minute later cannot
     * both send it. A channel that throws marks its own delivery failed with the reason
     * and the loop carries on, so one bad recipient does not stop the rest.
     */
    public function flushChannels(string $eventId): int
    {
        $event = DB::table('outbox_events')->where('id', $eventId)->first();

        if ($event === null) {
            return 0;
        }

        /** @var array<string, mixed> $eventRow */
        $eventRow = (array) $event;
        $payload = $this->payloadOf($eventRow);
        $eventType = (string) $eventRow['event_type'];

        $pending = DB::table('notification_deliveries')
            ->where('outbox_event_id', $eventId)
            ->where('status', 'pending')
            ->pluck('id')
            ->all();

        $sent = 0;

        foreach ($pending as $deliveryId) {
            if ($this->sendOne((string) $deliveryId, $eventType, $payload)) {
                $sent++;
            }
        }

        return $sent;
    }

    /**
     * Claim one delivery row, and send it only if nobody else holds it.
     *
     * The row is taken inside a transaction and held until its own status says what
     * happened, so the two runners that can reach the same event - the request that
     * flushed it inline and the sweep that reaches it later - cannot both send it. The
     * one that finds it already `sent`, `failed` or `skipped` leaves it alone.
     *
     * @param  array<string, mixed>  $payload
     */
    private function sendOne(string $deliveryId, string $eventType, array $payload): bool
    {
        return DB::transaction(function () use ($deliveryId, $eventType, $payload): bool {
            $row = DB::table('notification_deliveries')
                ->where('id', $deliveryId)
                ->lockForUpdate()
                ->first();

            if ($row === null || (string) $row->status !== 'pending') {
                return false;
            }

            $attempts = (int) $row->attempts + 1;
            $channel = $this->channel((string) $row->channel);

            if ($channel === null) {
                // Queued for a channel this build does not have: say so rather than
                // leave it pending forever.
                $this->markDelivery($deliveryId, 'skipped', 0, 'channel_unavailable');

                return false;
            }

            try {
                $channel->send((string) $row->user_id, $eventType, $payload);

                $this->markDelivery($deliveryId, 'sent', $attempts, null);

                return true;
            } catch (ChannelSkipped $skip) {
                // Nothing to send to, or switched off: not a failure, and not a retry.
                $this->markDelivery($deliveryId, 'skipped', $attempts, mb_substr($skip->getMessage(), 0, 500));

                return false;
            } catch (Throwable $failure) {
                $this->markDelivery($deliveryId, 'failed', $attempts, mb_substr($failure->getMessage(), 0, 500));

                return false;
            }
        });
    }

    private function markDelivery(string $id, string $status, int $attempts, ?string $error): void
    {
        DB::table('notification_deliveries')
            ->where('id', $id)
            ->update([
                'status' => $status,
                'attempts' => $attempts,
                'last_error' => $error,
                'sent_at' => $status === 'sent' ? now() : null,
            ]);
    }

    /**
     * The event payload as an array. The column is json, and a driver may hand it back
     * as a string or already decoded.
     *
     * @param  array<string, mixed>  $eventRow
     * @return array<string, mixed>
     */
    private function payloadOf(array $eventRow): array
    {
        $raw = $eventRow['payload'] ?? [];

        if (is_array($raw)) {
            /** @var array<string, mixed> $raw */
            return $raw;
        }

        $decoded = is_string($raw) ? json_decode($raw, true) : null;

        return is_array($decoded) ? $decoded : [];
    }

    private function channel(string $name): ?Channel
    {
        return match ($name) {
            'email' => app(MailChannel::class),
            'sms' => app(SmsChannel::class),
            'push' => app(PushChannel::class),
            default => null,
        };
    }

    /**
     * The channels that are switched on, by name. In-app is not one of them: it is the
     * notification row itself, written before any of these run.
     *
     * @return array<int, string>
     */
    private function enabledChannels(): array
    {
        return array_values(array_filter(
            ['email', 'sms', 'push'],
            static fn (string $channel): bool => (bool) config('notifications.channels.'.$channel, false),
        ));
    }

    /**
     * Count the attempt, say why it failed, and decide whether to retry or stop.
     *
     * The bookkeeping is its own transaction: the failed delivery has rolled back,
     * and what is left to write is the fact that it failed.
     *
     * @return string 'failed' or 'quarantined'
     */
    private function recordFailure(string $id, Throwable $failure): string
    {
        return DB::transaction(function () use ($id, $failure): string {
            $event = DB::table('outbox_events')
                ->where('id', $id)
                ->lockForUpdate()
                ->first();

            if ($event === null) {
                return 'failed';
            }

            /** @var array<string, mixed> $row */
            $row = (array) $event;
            $attempts = (int) $row['attempts'] + 1;
            $now = now();

            DB::table('outbox_events')
                ->where('id', $id)
                ->update([
                    'attempts' => $attempts,
                    'last_error' => Str::limit($failure->getMessage(), 1000, ''),
                    'available_at' => $now->copy()->addSeconds($this->delayFor($attempts)),
                    'failed_at' => $attempts >= self::MAX_ATTEMPTS ? $now : null,
                ]);

            return $attempts >= self::MAX_ATTEMPTS ? 'quarantined' : 'failed';
        });
    }

    private function delayFor(int $attempts): int
    {
        $delay = self::BASE_DELAY_SECONDS * (2 ** max(0, $attempts - 1));

        return min($delay, self::MAX_DELAY_SECONDS);
    }
}
