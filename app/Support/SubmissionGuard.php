<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * One press, one change.
 *
 * A button on the web is not a single event: a double tap, a slow connection that keeps
 * the button live, or a browser that retries a request can all deliver the same press
 * twice. The client hides the button while the request is open, but the client is a
 * suggestion - the promise is kept here, by a unique row in the database. The first
 * press inserts the key and does the work; every repeat hits the unique index and is
 * answered without touching anything.
 *
 * The key is the action, the person and the token the page was rendered with. Two
 * different actions are never the same press, and a page that has been answered carries
 * a new token, so the next deliberate press is a new row.
 */
final class SubmissionGuard
{
    /** A claim older than this is stale: the response it belonged to never arrived. */
    private const WINDOW_SECONDS = 120;

    /**
     * Claim one press. True when this call is the one that should run the work.
     */
    public static function claim(string $key, string $action, ?string $actorId): bool
    {
        try {
            // A retry after the window is a new press: the first attempt is not in flight
            // any more, whatever happened to it.
            DB::table('submission_tokens')
                ->where('created_at', '<', now()->subSeconds(self::WINDOW_SECONDS))
                ->delete();

            DB::table('submission_tokens')->insert([
                'key' => $key,
                'action' => $action,
                'actor_id' => $actorId,
                'created_at' => now(),
            ]);

            return true;
        } catch (QueryException $exception) {
            // The unique key is the answer: somebody already claimed this press.
            if (self::isDuplicate($exception)) {
                return false;
            }

            // Anything else (a table that is not there yet, a database that blinked) must
            // not turn a working screen into a broken one. The button is still guarded on
            // the client; this layer simply has nothing to say.
            report($exception);

            return true;
        }
    }

    /** Release a claim whose work threw: the press did not happen, so it may be retried. */
    public static function release(string $key): void
    {
        DB::table('submission_tokens')->where('key', $key)->delete();
    }

    /** The key a press is claimed under: one action, one person, one rendered token. */
    public static function key(string $action, ?string $actorId, string $token): string
    {
        return hash('sha256', $action.'|'.($actorId ?? 'guest').'|'.$token);
    }

    private static function isDuplicate(QueryException $exception): bool
    {
        $errorInfo = $exception->errorInfo;

        return ($errorInfo[1] ?? null) === 1062 || $exception->getCode() === '23000';
    }
}
