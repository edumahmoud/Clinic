<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Turns committed outbox rows into in-app notifications.
 *
 * Idempotent by construction: the (user, event) unique key means dispatching the
 * same row twice inserts nothing the second time, and a row is marked processed in
 * the same transaction that delivered it.
 */
final class OutboxDispatcher
{
    /**
     * @return array{examined: int, delivered: int, skipped: int}
     */
    public function dispatch(int $limit = 200): array
    {
        $examined = 0;
        $delivered = 0;
        $skipped = 0;

        $ids = DB::table('outbox_events')
            ->whereNull('processed_at')
            ->where('available_at', '<=', now())
            ->orderBy('occurred_at')
            ->limit($limit)
            ->pluck('id')
            ->all();

        foreach ($ids as $id) {
            $outcome = DB::transaction(function () use ($id): string {
                $event = DB::table('outbox_events')
                    ->where('id', $id)
                    ->whereNull('processed_at')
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
                    ]);

                return $written > 0 ? 'delivered' : 'skipped';
            });

            $examined++;

            if ($outcome === 'delivered') {
                $delivered++;
            } else {
                $skipped++;
            }
        }

        return ['examined' => $examined, 'delivered' => $delivered, 'skipped' => $skipped];
    }
}
