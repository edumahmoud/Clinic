<?php

declare(strict_types=1);

namespace App\Messaging;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * The credential a patient's code is sent with, and where it came from.
 *
 * The centre's own row answers first, and the deployment's environment answers when there
 * is no row: a clinic that has not opened the screen keeps sending exactly as it did, and
 * one that has saved a key is never overruled by a variable nobody can see. Which of the
 * two answered travels with the answer, because "it worked yesterday" is the question a
 * manager actually asks, and the screen has to be able to say which one he is looking at.
 *
 * The secret itself never leaves this class: callers get what they need to send a message,
 * and the screen gets four characters and a source. There is no method here that returns
 * the key to a caller that could print it.
 */
final class MessagingCredentials
{
    public const AUTHEVO = 'authevo';

    /**
     * The credential in force for a centre, as the sender needs it.
     *
     * @return array{gateway: string, key: string, base_url: string, language: string, source: string, last4: string|null, updated_at: string|null, updated_by: string|null}
     */
    public static function forProvider(?string $providerId): array
    {
        $row = self::row($providerId);

        $stored = $row === null ? '' : self::decrypt((string) $row['api_key_ciphertext']);

        if ($stored !== '') {
            return [
                'gateway' => (string) ($row['gateway'] ?? self::AUTHEVO),
                'key' => $stored,
                'base_url' => self::orEnv($row['base_url'] ?? null, 'services.authevo.base_url', 'https://api.authevo.dev'),
                'language' => self::orEnv($row['language'] ?? null, 'services.authevo.language', 'ar'),
                'source' => 'database',
                'last4' => (string) ($row['api_key_last4'] ?? substr($stored, -4)),
                'updated_at' => ($row['updated_at'] ?? null) === null ? null : (string) $row['updated_at'],
                'updated_by' => ($row['updated_by_user_id'] ?? null) === null ? null : (string) $row['updated_by_user_id'],
            ];
        }

        // No row, or a row whose secret cannot be read: the deployment's own settings are
        // the answer, and the screen says so rather than showing an empty key.
        $envKey = (string) config('services.authevo.key', '');

        return [
            'gateway' => (string) config('notifications.sms.gateway', self::AUTHEVO),
            'key' => $envKey,
            'base_url' => (string) config('services.authevo.base_url', 'https://api.authevo.dev'),
            'language' => (string) config('services.authevo.language', 'ar'),
            'source' => 'environment',
            'last4' => $envKey === '' ? null : substr($envKey, -4),
            'updated_at' => $row === null ? null : (string) $row['updated_at'],
            'updated_by' => $row === null || ($row['updated_by_user_id'] ?? null) === null ? null : (string) $row['updated_by_user_id'],
        ];
    }

    /**
     * The centre this deployment serves, for the paths that have no provider in hand: a
     * patient's code is sent before anyone has chosen a centre.
     */
    public static function deploymentProviderId(): ?string
    {
        $configured = config('clinic.provider_id');

        if (is_string($configured) && trim($configured) !== '') {
            return trim($configured);
        }

        $first = DB::table('providers')
            ->whereIn('status', ['active', 'pending'])
            ->orderByRaw("case when status = 'active' then 0 else 1 end")
            ->orderBy('created_at')
            ->value('id');

        return is_string($first) && $first !== '' ? $first : null;
    }

    /**
     * Save what the manager typed. A blank key keeps the stored one: saving the endpoint
     * must never quietly erase the secret beside it.
     *
     * @param  array{gateway?: string|null, api_key?: string|null, base_url?: string|null, language?: string|null}  $data
     * @return array{key_changed: bool, before: array<string, mixed>, after: array<string, mixed>}
     */
    public static function save(string $providerId, array $data, ?string $userId): array
    {
        $row = self::row($providerId);
        $before = [
            'gateway' => $row === null ? null : (string) $row['gateway'],
            'base_url' => $row === null ? null : ($row['base_url'] === null ? null : (string) $row['base_url']),
            'language' => $row === null ? null : ($row['language'] === null ? null : (string) $row['language']),
            // The audit says that a key was there, never what it was.
            'key' => $row === null ? 'absent' : 'set',
        ];

        $typed = isset($data['api_key']) ? trim((string) $data['api_key']) : '';
        $keyChanged = $typed !== '';

        $record = [
            'gateway' => (string) ($data['gateway'] ?? ($row['gateway'] ?? self::AUTHEVO)),
            'base_url' => self::nullish($data['base_url'] ?? ($row['base_url'] ?? null)),
            'language' => self::nullish($data['language'] ?? ($row['language'] ?? null)),
            'updated_by_user_id' => $userId,
            'updated_at' => now(),
        ];

        if ($keyChanged) {
            $record['api_key_ciphertext'] = Crypt::encryptString($typed);
            $record['api_key_last4'] = substr($typed, -4);
        } elseif ($row === null) {
            // A first save with no key is not a credential: there is nothing to send with.
            // The row is still written so the endpoint and the language can be kept, with
            // an empty secret the resolver reads as "the environment answers".
            $record['api_key_ciphertext'] = Crypt::encryptString('');
            $record['api_key_last4'] = '----';
        }

        if ($row === null) {
            DB::table('provider_messaging_credentials')->insert($record + [
                'id' => (string) Str::uuid(),
                'provider_id' => $providerId,
                'created_at' => now(),
            ]);
        } else {
            DB::table('provider_messaging_credentials')->where('provider_id', $providerId)->update($record);
        }

        $after = [
            'gateway' => $record['gateway'],
            'base_url' => $record['base_url'],
            'language' => $record['language'],
            'key' => $keyChanged ? 'changed' : ($row === null ? 'absent' : 'set'),
        ];

        return ['key_changed' => $keyChanged, 'before' => $before, 'after' => $after];
    }

    /**
     * Send one message and hand back exactly what the provider said.
     *
     * This is the button that answers "why is no code arriving": the answer is the
     * provider's own status, sentence and error code, unedited, so a refusal like
     * DEPOSIT_REQUIRED reads as the provider's words rather than as our guess.
     *
     * @return array{ok: bool, status: int|null, message: string|null, error_code: string|null, raw: array<string, mixed>|string|null}
     */
    public static function probe(?string $providerId, string $phone, ?string $unsavedKey = null, ?string $code = null): array
    {
        $credential = self::forProvider($providerId);
        $key = $unsavedKey !== null && trim($unsavedKey) !== '' ? trim($unsavedKey) : $credential['key'];

        if ($key === '') {
            return [
                'ok' => false,
                'status' => null,
                'message' => 'لا يوجد مفتاح محفوظ ولا مفتاح في إعدادات السيرفر.',
                'error_code' => 'no_key',
                'raw' => null,
            ];
        }

        $url = rtrim($credential['base_url'], '/').'/v1/otp/deliver';
        // A test message is a real message: the code is obviously not a real one, so a
        // patient who receives it by mistake is not left guessing what it is for.
        $body = [
            'phone' => $phone,
            'code' => $code ?? '000000',
            'language' => $credential['language'],
        ];

        try {
            $response = Http::withToken($key)
                ->acceptJson()
                ->asJson()
                ->timeout(12)
                ->withHeaders(['Idempotency-Key' => (string) Str::uuid()])
                ->post($url, $body);
        } catch (\Throwable $exception) {
            return [
                'ok' => false,
                'status' => null,
                'message' => 'تعذر الوصول إلى مزوّد الرسائل: '.$exception->getMessage(),
                'error_code' => 'unreachable',
                'raw' => null,
            ];
        }

        $json = $response->json();
        $raw = is_array($json) ? $json : $response->body();

        $errorCode = null;

        if (is_array($json)) {
            $candidate = $json['error']['code'] ?? $json['error'] ?? null;
            $errorCode = is_string($candidate) && $candidate !== '' ? $candidate : null;
        }

        $message = null;

        if (is_array($json)) {
            $candidate = $json['message'] ?? $json['error']['message'] ?? null;
            $message = is_string($candidate) && $candidate !== '' ? $candidate : null;
        }

        return [
            'ok' => $response->successful(),
            'status' => $response->status(),
            'message' => $message,
            'error_code' => $errorCode,
            'raw' => $raw,
        ];
    }

    /** @return array<string, mixed>|null */
    private static function row(?string $providerId): ?array
    {
        if ($providerId === null || $providerId === '') {
            return null;
        }

        try {
            $row = DB::table('provider_messaging_credentials')->where('provider_id', $providerId)->first();
        } catch (QueryException) {
            // The table is the migration's, and a deployment can land before it runs. A
            // centre whose row cannot be read sends with its environment settings, which
            // is exactly what it did before this table existed.
            return null;
        }

        return $row === null ? null : (array) $row;
    }

    private static function decrypt(string $ciphertext): string
    {
        try {
            return Crypt::decryptString($ciphertext);
        } catch (DecryptException) {
            // A key that cannot be decrypted is a key that cannot be used: the caller falls
            // back to the environment rather than sending with a broken secret.
            return '';
        }
    }

    private static function orEnv(mixed $stored, string $configKey, string $fallback): string
    {
        if (is_string($stored) && trim($stored) !== '') {
            return trim($stored);
        }

        $value = config($configKey, $fallback);

        return is_string($value) && trim($value) !== '' ? trim($value) : $fallback;
    }

    private static function nullish(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $text = trim((string) $value);

        return $text === '' ? null : $text;
    }
}
