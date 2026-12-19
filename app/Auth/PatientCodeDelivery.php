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
        $key = (string) config('services.authevo.key', '');

        if ($key === '') {
            Log::info('patient login code not delivered: no provider configured', ['phone' => $phone]);

            return false;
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

            return false;
        }

        $messageId = (string) $response->json('data.message_id', '');

        // "sent" is the provider accepting the message, not WhatsApp taking it: a number
        // that is not on WhatsApp fails a second later, and the patient waits for a code
        // that will never come. Ask what became of it before calling it delivered.
        if ($messageId !== '' && ! $this->reachedWhatsApp($messageId, $key)) {
            Log::warning('patient login code not delivered', [
                'phone' => $phone,
                'message_id' => $messageId,
                'status' => 'failed',
            ]);

            return false;
        }

        Log::info('patient login code delivered', [
            'phone' => $phone,
            'message_id' => $messageId,
        ]);

        return true;
    }

    /**
     * Whether WhatsApp took the message.
     *
     * A failed status is the only answer that blocks the send: `sent` means it is on its
     * way and a later `delivered` or `read` only confirms it. An answer we cannot read
     * is not treated as a failure, because the message may well have gone out.
     */
    private function reachedWhatsApp(string $messageId, string $key): bool
    {
        $url = rtrim((string) config('services.authevo.base_url', 'https://api.authevo.dev'), '/')
            .'/v1/otp/status/'.rawurlencode($messageId);

        for ($attempt = 0; $attempt < 3; $attempt++) {
            $status = '';

            try {
                $response = Http::withToken($key)->acceptJson()->timeout(8)->get($url);

                $status = (string) ($response->successful() ? $response->json('data.status', '') : '');
            } catch (Throwable) {
                $status = '';
            }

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
