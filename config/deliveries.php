<?php

declare(strict_types=1);

/**
 * How the waiting messages are drained.
 *
 * This deployment has no queue worker: the platform is serverless and nothing outlives
 * the request. So the outbox is drained from outside the request, by the internal flush
 * door that the platform's cron calls, and lazily by an ordinary API request that finds
 * work older than the grace period. The token is the whole authorisation for the door:
 * an unset token shuts it.
 */
return [
    'flush_token' => env('DELIVERIES_FLUSH_TOKEN'),

    'flush_batch' => (int) env('DELIVERIES_FLUSH_BATCH', 20),

    'pending_after_seconds' => (int) env('DELIVERIES_PENDING_AFTER_SECONDS', 10),

    'lazy_flush' => (bool) env('DELIVERIES_LAZY_FLUSH', true),
];
