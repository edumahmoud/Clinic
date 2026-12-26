<?php

declare(strict_types=1);

namespace App\Auth;

use App\Messaging\MessagingCredentials;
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
 *
 * Which key carries it is the centre's decision, not this class's: the manager's own
 * row answers when it exists, the deployment's environment answers when it does not.
 * See MessagingCredentials.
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
     * @return array{accepted: bool, message_id: string|null, status: int|null, error: string|null}
     */
    public function deliver(string $phone, string $code): array
    {
        $credential = $this->credential();
        $key = $credential['key'];

        if ($key === '') {
            Log::info('patient login code not delivered: no provider configured', ['phone' => $phone]);

            return ['accepted' => false, 'message_id' => null, 'status' => null, 'error' => 'no_provider'];
        }

        $response = Http::withToken($key)
            ->acceptJson()
            ->asJson()
            // Ten seconds is the ceiling: a patient is holding a phone, and a request
            // that waits longer than this has already failed them. What the provider
            // said - or that it said nothing - is recorded on the row.
            ->timeout(10)
            ->withHeaders(['Idempotency-Key' => (string) Str::uuid()])
            ->post(rtrim($credential['base_url'], '/').'/v1/otp/deliver', [
                'phone' => $phone,
                'code' => $code,
                'language' => $credential['language'],
            ]);

        if (! $response->successful()) {
            $error = $response->json('error.code');
            $error = is_string($error) && $error !== '' ? $error : 'provider_refused';

            Log::warning('patient login code not delivered', [
                'phone' => $phone,
                'status' => $response->status(),
                'error' => $error,
            ]);

            // The status and the provider's own error code go back with the refusal: a
            // refusal because of the provider's cooldown is not a failed code, and the
            // caller cannot tell the two apart from `accepted` alone.
            return [
                'accepted' => false,
                'message_id' => null,
                'status' => $response->status(),
                'error' => $error,
            ];
        }

        $rawMessageId = $response->json('data.message_id', '');
        $messageId = is_string($rawMessageId) && $rawMessageId !== '' ? $rawMessageId : null;

        // The answer is "the provider took it", and it is answered immediately: asking
        // the provider what became of the message costs seconds on every send and never
        // catches the failure in time - a number that is not on WhatsApp is reported
        // failed a minute later, by the recheck, not here.

        Log::info('patient login code delivered', [
            'phone' => $phone,
            'message_id' => $messageId,
        ]);

        return [
            'accepted' => true,
            'message_id' => $messageId,
            'status' => $response->status(),
            'error' => null,
        ];
    }

    /**
     * The credential in force, resolved once per call so a send and its status check
     * cannot disagree about which key they are using.
     *
     * @return array{gateway: string, key: string, base_url: string, language: string, source: string, last4: string|null, updated_at: string|null, updated_by: string|null}
     */
    private function credential(): array
    {
        return MessagingCredentials::forProvider(MessagingCredentials::deploymentProviderId());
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
        $credential = $this->credential();
        $key = $credential['key'];

        if ($key === '' || $messageId === '') {
            return ['status' => null, 'reason' => null];
        }

        $url = rtrim($credential['base_url'], '/')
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
}
