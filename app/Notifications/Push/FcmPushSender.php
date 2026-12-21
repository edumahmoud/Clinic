<?php

declare(strict_types=1);

namespace App\Notifications\Push;

use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Cache;
use RuntimeException;

/**
 * Firebase Cloud Messaging, over the v1 API.
 *
 * The v1 endpoint does not take a server key: it takes a short-lived OAuth token minted
 * from a service account's private key, which is why the key lives in configuration and
 * never in the repository. The token is cached for its hour, so a run of notifications
 * signs once instead of once per phone.
 *
 * The message carries both a notification (so Android draws it while the app is closed)
 * and data (so the app opens the visit when it is tapped).
 */
final class FcmPushSender implements PushSender
{
    private const SCOPE = 'https://www.googleapis.com/auth/firebase.messaging';

    public function __construct(private readonly HttpFactory $http) {}

    public function send(string $token, string $title, string $body, array $data = []): void
    {
        $project = (string) config('notifications.fcm.project_id', '');

        if ($project === '') {
            throw new RuntimeException('fcm_not_configured');
        }

        $response = $this->http
            ->withToken($this->accessToken())
            ->acceptJson()
            ->post('https://fcm.googleapis.com/v1/projects/'.$project.'/messages:send', [
                'message' => [
                    'token' => $token,
                    'notification' => ['title' => $title, 'body' => $body],
                    'data' => array_map(static fn ($value): string => (string) $value, $data),
                    'android' => ['priority' => 'high'],
                ],
            ]);

        if ($response->failed()) {
            // A token Firebase no longer knows is the phone being wiped or the app
            // reinstalled: the message cannot arrive and never will, and the caller
            // records the failure against the delivery rather than retrying forever.
            throw new RuntimeException('fcm_'.$response->status());
        }
    }

    private function accessToken(): string
    {
        $cached = Cache::get('notifications.fcm.access_token');

        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $issuedAt = time();
        $claims = [
            'iss' => (string) config('notifications.fcm.client_email', ''),
            'scope' => self::SCOPE,
            'aud' => (string) config('notifications.fcm.token_uri', 'https://oauth2.googleapis.com/token'),
            'iat' => $issuedAt,
            'exp' => $issuedAt + 3600,
        ];

        $assertion = $this->sign($claims);

        $response = $this->http
            ->asForm()
            ->acceptJson()
            ->post((string) config('notifications.fcm.token_uri', 'https://oauth2.googleapis.com/token'), [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $assertion,
            ]);

        if ($response->failed()) {
            throw new RuntimeException('fcm_oauth_'.$response->status());
        }

        /** @var array<string, mixed> $body */
        $body = (array) $response->json();
        $token = (string) ($body['access_token'] ?? '');

        if ($token === '') {
            throw new RuntimeException('fcm_oauth_no_token');
        }

        $expiresIn = (int) ($body['expires_in'] ?? 3600);
        Cache::put('notifications.fcm.access_token', $token, max(60, $expiresIn - 60));

        return $token;
    }

    /**
     * @param  array<string, mixed>  $claims
     */
    private function sign(array $claims): string
    {
        $key = $this->privateKey();
        $segments = [
            self::base64Url(json_encode(['alg' => 'RS256', 'typ' => 'JWT'], JSON_THROW_ON_ERROR)),
            self::base64Url(json_encode($claims, JSON_THROW_ON_ERROR)),
        ];
        $signingInput = implode('.', $segments);

        $signature = '';
        $ok = openssl_sign($signingInput, $signature, $key, OPENSSL_ALGO_SHA256);

        if ($ok !== true) {
            throw new RuntimeException('fcm_key_unusable');
        }

        return $signingInput.'.'.self::base64Url($signature);
    }

    /**
     * The private key as it was stored: an environment value keeps its newlines as the
     * two characters \\n, so they are turned back into the line breaks the PEM needs.
     */
    private function privateKey(): string
    {
        $raw = (string) config('notifications.fcm.private_key', '');

        if ($raw === '') {
            throw new RuntimeException('fcm_not_configured');
        }

        return str_replace('\\n', "\n", $raw);
    }

    private static function base64Url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
