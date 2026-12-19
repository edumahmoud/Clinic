<?php

declare(strict_types=1);

namespace App\Auth;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Delivering a patient sign-in code over WhatsApp, through Authevo.
 *
 * Authevo's /v1/otp/send generates and keeps the code. /v1/otp/deliver carries a code
 * we generated instead, so the code, its hash and its lifetime stay in this
 * application and the provider only delivers it. Deliver accepts exactly six digits,
 * which is what PatientLogin issues.
 *
 * The code itself is never written to the log: the phone number, the provider's
 * message id and its error code are what a support question needs, and a code in a
 * log is a credential in a log.
 */
final class PatientCodeDelivery
{
    /** True when the provider accepted the message for delivery. */
    public function send(string $phone, string $code): bool
    {
        return $this->deliver($phone, $code)['accepted'];
    }

    /**
     * Send, and hand back the provider's message id with the answer.
     *
     * The id is what a later check needs: "sent" is the provider taking the message, and
     * a number that is not on WhatsApp fails a second or a minute later, when nothing is
     * left in the request to notice it.
     *
     * @return array{accepted: bool, message_id: string|null}
     */
    public function deliver(string $phone, string $code): array
    {
        $key = (string) config('services.authevo.key', '');

        if ($key === '') {
            Log::info('patient login code not delivered: no provider configured', ['phone' => $phone]);

            return ['accepted' => false, 'message_id' => null];
        }

        $response = Http::withToken($key)
            ->acceptJson()
            ->asJson()
            ->timeout(15)
            ->withHeaders(['Idempotency-Key' => (string) Str::uuid()])
            ->post(rtrim((string) config('services.authevo.base_url', 'https://api.authevo.dev'), '/').'/v1/otp/deliver', [
                'phone' => $phone,
                'code' => $code,
                'language' => (string) config('services.authevo.language', 'ar'),
            ]);

        if (! $response->successful()) {
            Log::warning('patient login code not delivered', [
                'phone' => $phone,
                'status' => $response->status(),
                'error' => $response->json('error.code'),
            ]);

            return ['accepted' => false, 'message_id' => null];
        }

        $rawMessageId = $response->json('data.message_id', '');
        $messageId = is_string($rawMessageId) && $rawMessageId !== '' ? $rawMessageId : null;

        // "sent" is the provider accepting the message, not WhatsApp taking it: a number
        // that is not on WhatsApp fails a second later, and the patient waits for a code
        // that will never come. Ask what became of it before calling it delivered.
        if ($messageId !== null && ! $this->reachedWhatsApp($messageId)) {
            Log::warning('patient login code not delivered', [
                'phone' => $phone,
                'message_id' => $messageId,
                'status' => 'failed',
            ]);

            return ['accepted' => false, 'message_id' => $messageId];
        }

        Log::info('patient login code delivered', [
            'phone' => $phone,
            'message_id' => $messageId,
        ]);

        return ['accepted' => true, 'message_id' => $messageId];
    }

    /**
     * What the provider says about one message now.
     *
     * `status` is null when the answer could not be read: that is not a failure, it is
     * not knowing, and the caller decides what to do with it.
     *
     * @return array{status: string|null, reason: string|null}
     */
    public function statusOf(string $messageId): array
    {
        $key = (string) config('services.authevo.key', '');

        if ($key === '' || $messageId === '') {
            return ['status' => null, 'reason' => null];
        }

        $url = rtrim((string) config('services.authevo.base_url', 'https://api.authevo.dev'), '/')
            .'/v1/otp/status/'.rawurlencode($messageId);

        try {
            $response = Http::withToken($key)->acceptJson()->timeout(8)->get($url);
        } catch (Throwable) {
            return ['status' => null, 'reason' => null];
        }

        if (! $response->successful()) {
            return ['status' => null, 'reason' => null];
        }

        $status = (string) $response->json('data.status', '');
        $reason = $response->json('data.error.code') ?? $response->json('data.failure_reason');

        return [
            'status' => $status === '' ? null : $status,
            'reason' => is_string($reason) && $reason !== '' ? $reason : null,
        ];
    }

    /**
     * Whether WhatsApp took the message.
     *
     * A failed status is the only answer that blocks the send: `sent` means it is on its
     * way and a later `delivered` or `read` only confirms it. An answer we cannot read
     * is not treated as a failure, because the message may well have gone out.
     */
    private function reachedWhatsApp(string $messageId): bool
    {
        for ($attempt = 0; $attempt < 3; $attempt++) {
            $status = (string) ($this->statusOf($messageId)['status'] ?? '');

            if ($status === 'failed') {
                return false;
            }

            if (in_array($status, ['delivered', 'read'], true)) {
                return true;
            }

            sleep(1);
        }

        return true;
    }
}
