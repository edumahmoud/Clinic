<?php

declare(strict_types=1);

namespace App\Auth;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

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

        Log::info('patient login code delivered', [
            'phone' => $phone,
            'message_id' => (string) $response->json('data.message_id'),
        ]);

        return true;
    }
}
