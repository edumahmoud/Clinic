<?php

declare(strict_types=1);

namespace App\Auth;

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

        try {
            $status = $this->delivery->send($payload['phone'], $payload['code']) ? 'sent' : 'failed';
        } catch (Throwable $exception) {
            $status = 'failed';

            Log::warning('patient code delivery threw', [
                'row' => $table.'#'.$id,
                'error' => $exception->getMessage(),
            ]);
        }

        DB::table($table)->where('id', $id)->update([
            'delivery_status' => $status,
            'delivery_payload' => null,
        ]);

        if ($status === 'failed') {
            Log::warning('patient code delivery failed', ['row' => $table.'#'.$id]);
        }

        return $status;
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
