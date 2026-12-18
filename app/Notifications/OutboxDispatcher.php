<?php

declare(strict_types=1);

namespace App\Notifications;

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
                if (! is_string($userId) || Str::isUuid($userId) === false) {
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
