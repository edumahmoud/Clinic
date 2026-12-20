<?php

declare(strict_types=1);

namespace App\Auth;

use Carbon\CarbonImmutable as Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The message waits in the row until something outside the request sends it.
 *
 * The provider takes seconds to accept a message and a patient tapping "send me a code"
 * is holding a phone, so the answer is the row and the message waits. This deployment
 * has no queue worker, so waiting messages are drained by `flush()`: from the internal
 * door the platform's cron calls every minute, and from an ordinary API request that
 * finds work older than the grace period.
 *
 * The claim is a single statement per row, `pending` to `sending`, so two flushes that
 * run at the same moment never send the same code twice. A row that is claimed and then
 * lost with its process stays in `sending` and shows up in the log rather than being
 * sent a second time behind the patient's back.
 */
final class PatientCodeDispatcher
{
    public const REGISTRATION = 'patient_registration_intents';

    public const SIGN_IN = 'patient_login_codes';

    /** How long a message's own answer stays good enough before it is asked again. */
    private const RECHECK_EVERY_MINUTES = 2;

    /** How far back a code already accepted for a number counts as the one on its way. */
    private const COOLDOWN_REUSE_SECONDS = 120;

    public function __construct(private readonly PatientCodeDelivery $delivery) {}

    /** Write the message the flush will send, encrypted, on the row it belongs to. */
    public function queue(string $table, string $id, string $phone, string $code): void
    {
        DB::table($table)->where('id', $id)->update([
            'delivery_status' => 'pending',
            'delivery_payload' => Crypt::encryptString((string) json_encode(
                ['phone' => $phone, 'code' => $code],
                JSON_THROW_ON_ERROR,
            )),
        ]);
    }

    /**
     * Send this one row inside the request that asked for it.
     *
     * A patient who taps "send me a code" is waiting on the phone in their hand, so the
     * request that writes the code sends it: the outbox is for the platform's cron and
     * for anything a request could not finish, not a place a message waits while nobody
     * is looking. The answer is the row's real outcome - the provider's message id when
     * it took the message, the reason when it did not - never an assumption that it
     * went out.
     *
     * @return array{status: string, reason: string|null, message_id: string|null}
     */
    public function sendNow(string $table, string $id): array
    {
        $claimed = DB::table($table)
            ->where('id', $id)
            ->where('delivery_status', 'pending')
            ->update(['delivery_status' => 'sending']);

        // Another request claimed it first; whatever it found is the answer.
        if ($claimed === 1) {
            $this->deliver($table, $id);
        }

        $row = DB::table($table)->where('id', $id)->first(['delivery_status', 'failure_reason', 'authevo_message_id']);

        if ($row === null) {
            return ['status' => 'unknown', 'reason' => null, 'message_id' => null];
        }

        /** @var array<string, mixed> $fields */
        $fields = (array) $row;

        return [
            'status' => (string) ($fields['delivery_status'] ?? 'unknown'),
            'reason' => is_string($fields['failure_reason'] ?? null) ? (string) $fields['failure_reason'] : null,
            'message_id' => is_string($fields['authevo_message_id'] ?? null) ? (string) $fields['authevo_message_id'] : null,
        ];
    }

    /**
     * Messages that have waited longer than they should have, for the log.
     *
     * @return array<int, array{table: string, id: string, waited_seconds: int}>
     */
    public function stale(int $olderThanSeconds = 60, int $limit = 20): array
    {
        $stale = [];
        $cutoff = now()->subSeconds(max(0, $olderThanSeconds));

        foreach ([self::REGISTRATION, self::SIGN_IN] as $table) {
            $rows = DB::table($table)
                ->whereIn('delivery_status', ['pending', 'sending'])
                ->where('created_at', '<=', $cutoff)
                ->orderBy('created_at')
                ->limit($limit)
                ->get(['id', 'created_at']);

            foreach ($rows as $row) {
                /** @var array<string, mixed> $fields */
                $fields = (array) $row;
                $createdAt = Carbon::parse((string) ($fields['created_at'] ?? 'now'));

                $stale[] = [
                    'table' => $table,
                    'id' => (string) ($fields['id'] ?? ''),
                    'waited_seconds' => max(0, (int) $createdAt->diffInSeconds(now())),
                ];
            }
        }

        return $stale;
    }

    /**
     * Send what is waiting, oldest first, and record the outcome on each row.
     *
     * @return array{claimed: int, sent: int, failed: int}
     */
    public function flush(int $olderThanSeconds = 0, int $limit = 20): array
    {
        $result = ['claimed' => 0, 'sent' => 0, 'failed' => 0];

        foreach ([self::REGISTRATION, self::SIGN_IN] as $table) {
            $rows = DB::table($table)
                ->where('delivery_status', 'pending')
                ->whereNotNull('delivery_payload')
                ->where('created_at', '<=', now()->subSeconds(max(0, $olderThanSeconds)))
                ->orderBy('created_at')
                ->limit(max(1, $limit))
                ->pluck('id');

            foreach ($rows as $id) {
                $claimed = DB::table($table)
                    ->where('id', (string) $id)
                    ->where('delivery_status', 'pending')
                    ->update(['delivery_status' => 'sending']);

                if ($claimed !== 1) {
                    continue;
                }

                $result['claimed']++;
                $result[$this->deliver($table, (string) $id)]++;
            }
        }

        return $result;
    }

    /** What became of one message, or null when no row carries that id. */
    /**
     * What the provider said about this message, or null when it said nothing.
     *
     * The status a client polls and the reason behind it are the same row, so they are
     * read the same way: a client told "failed" is also told why, from the row.
     */
    public function reasonFor(string $id): ?string
    {
        foreach ([self::REGISTRATION, self::SIGN_IN] as $table) {
            $reason = DB::table($table)->where('id', $id)->value('failure_reason');

            if (is_string($reason) && $reason !== '') {
                return $reason;
            }
        }

        return null;
    }

    public function status(string $id): ?string
    {
        foreach ([self::REGISTRATION, self::SIGN_IN] as $table) {
            $status = DB::table($table)->where('id', $id)->value('delivery_status');

            if ($status !== null) {
                return (string) $status;
            }
        }

        return null;
    }

    /**
     * Ask the provider again about messages it accepted a while ago.
     *
     * A number that is not on WhatsApp fails after the request that sent it has gone, so
     * "sent" is corrected here rather than at send time. Only rows old enough to have an
     * answer are asked about, and only once per window, so a flush every minute does not
     * turn into a poll of the provider.
     *
     * @return array{checked: int, failed: int}
     */
    public function recheck(int $afterSeconds = 120, int $limit = 25): array
    {
        $result = ['checked' => 0, 'failed' => 0];

        foreach ([self::REGISTRATION, self::SIGN_IN] as $table) {
            $rows = DB::table($table)
                ->where('delivery_status', 'sent')
                ->whereNotNull('authevo_message_id')
                ->where('created_at', '<=', now()->subSeconds(max(0, $afterSeconds)))
                ->where(function ($query): void {
                    $query->whereNull('delivery_checked_at')
                        ->orWhere('delivery_checked_at', '<=', now()->subMinutes(self::RECHECK_EVERY_MINUTES));
                })
                ->orderBy('created_at')
                ->limit(max(1, $limit))
                ->get(['id', 'authevo_message_id']);

            foreach ($rows as $row) {
                /** @var array<string, mixed> $fields */
                $fields = (array) $row;
                $result['checked']++;
                $result[$this->recheckRow($table, (string) $fields['id'], (string) $fields['authevo_message_id'])]++;
            }
        }

        return $result;
    }

    /**
     * Ask about the one message a client is polling, and correct its row first.
     *
     * The client is already waiting on this id, so the answer it gets is the provider's
     * latest word, not the one the send happened to leave behind.
     */
    public function recheckOne(string $id, int $afterSeconds = 120): void
    {
        foreach ([self::REGISTRATION, self::SIGN_IN] as $table) {
            $row = DB::table($table)->where('id', $id)->first();

            if ($row === null) {
                continue;
            }

            /** @var array<string, mixed> $fields */
            $fields = (array) $row;

            if ((string) ($fields['delivery_status'] ?? '') !== 'sent') {
                return;
            }

            $messageId = $fields['authevo_message_id'] ?? null;

            if (! is_string($messageId) || $messageId === '') {
                return;
            }

            $createdAt = $fields['created_at'] ?? null;

            if (is_string($createdAt) && now()->lt(Carbon::parse($createdAt)->addSeconds(max(0, $afterSeconds)))) {
                return;
            }

            $checkedAt = $fields['delivery_checked_at'] ?? null;

            if (is_string($checkedAt) && now()->lt(Carbon::parse($checkedAt)->addMinutes(self::RECHECK_EVERY_MINUTES))) {
                return;
            }

            $this->recheckRow($table, $id, $messageId);

            return;
        }
    }

    /** Send one claimed row and write `sent` or `failed` on it. */
    private function deliver(string $table, string $id): string
    {
        $payload = $this->payload($table, $id);

        if ($payload === null) {
            DB::table($table)->where('id', $id)->update([
                'delivery_status' => 'failed',
                'delivery_payload' => null,
            ]);

            Log::warning('patient code delivery had no readable message', ['row' => $table.'#'.$id]);

            return 'failed';
        }

        $messageId = null;
        $reason = null;

        try {
            $receipt = $this->delivery->deliver($payload['phone'], $payload['code']);

            if ($receipt['accepted']) {
                $status = 'sent';
                $messageId = $receipt['message_id'];
            } elseif (($receipt['status'] ?? null) === 429) {
                // The provider refuses a second message to one number inside its
                // cooldown window. That is not a code that failed: a code was accepted
                // for this number moments ago, and it is the one the patient is waiting
                // for. Answering "failed" here tells a patient to try again while the
                // message is already on its way.
                $status = 'sent';
                $messageId = $this->recentMessageId($payload['phone']);
                $reason = 'provider_rate_limited';
            } else {
                $status = 'failed';
                $reason = (string) ($receipt['error'] ?? 'provider_refused');
            }
        } catch (Throwable $exception) {
            $status = 'failed';
            $reason = 'provider_unreachable';

            Log::warning('patient code delivery threw', [
                'row' => $table.'#'.$id,
                'error' => $exception->getMessage(),
            ]);
        }

        DB::table($table)->where('id', $id)->update([
            'delivery_status' => $status,
            'delivery_payload' => null,
            // The provider's id stays on the row: it is the handle a late failure is
            // found by, and the only way to ask about this exact message later.
            'authevo_message_id' => $messageId,
            // Every attempt carries its own reason, so a patient's "the code never
            // came" can be answered from the row instead of guessed at.
            'failure_reason' => $reason,
        ]);

        if ($status === 'failed') {
            Log::warning('patient code delivery failed', [
                'row' => $table.'#'.$id,
                'reason' => $reason,
            ]);
        }

        if ($reason === 'provider_rate_limited') {
            Log::info('patient code delivery answered by the cooldown', [
                'row' => $table.'#'.$id,
                'reused' => $messageId,
            ]);
        }

        return $status;
    }

    /** Ask the provider about one message and write the answer on its row. */
    private function recheckRow(string $table, string $id, string $messageId): string
    {
        $answer = $this->delivery->statusOf($messageId);

        if ($answer['status'] !== 'failed') {
            DB::table($table)->where('id', $id)->update(['delivery_checked_at' => now()]);

            return 'checked';
        }

        DB::table($table)->where('id', $id)->update([
            'delivery_status' => 'failed',
            'failure_reason' => $answer['reason'] ?? 'provider_failed',
            'delivery_checked_at' => now(),
        ]);

        Log::warning('patient code delivery failed after the fact', [
            'row' => $table.'#'.$id,
            'message_id' => $messageId,
        ]);

        return 'failed';
    }

    /**
     * The provider's id for the code this number was already sent, if it was sent
     * inside the provider's cooldown window.
     *
     * Both doors are searched: a registration that is still queued and a sign-in code
     * are the same message to the patient's phone, whichever table the row lives in.
     */
    private function recentMessageId(string $phone): ?string
    {
        $oldest = now()->subSeconds(self::COOLDOWN_REUSE_SECONDS);

        foreach ([self::REGISTRATION, self::SIGN_IN] as $table) {
            $row = DB::table($table)
                ->where('phone', $phone)
                ->whereNotNull('authevo_message_id')
                ->where('delivery_status', 'sent')
                ->orderByDesc('created_at')
                ->first(['authevo_message_id', 'created_at']);

            if ($row === null) {
                continue;
            }

            // Compared here, not in the query: the column is written in one timezone and
            // read in another, and a string comparison of the two silently decides the
            // row is hours old.
            $createdAt = $row->created_at ?? null;

            if (is_string($createdAt) && Carbon::parse($createdAt)->lt($oldest)) {
                continue;
            }

            $id = $row->authevo_message_id ?? null;

            if (is_string($id) && $id !== '') {
                return $id;
            }
        }

        return null;
    }

    /**
     * @return array{phone: string, code: string}|null
     */
    private function payload(string $table, string $id): ?array
    {
        $stored = DB::table($table)->where('id', $id)->value('delivery_payload');

        if (! is_string($stored) || $stored === '') {
            return null;
        }

        try {
            $decoded = json_decode(Crypt::decryptString($stored), true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            return null;
        }

        if (! is_array($decoded) || ! isset($decoded['phone'], $decoded['code'])) {
            return null;
        }

        return ['phone' => (string) $decoded['phone'], 'code' => (string) $decoded['code']];
    }
}
