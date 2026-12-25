<?php

declare(strict_types=1);

namespace App\Notifications\Push;

use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Cache;
use RuntimeException;

/**
 * Firebase Cloud Messaging, over the v1 API.
 *
 * The v1 endpoint does not take a server key: it takes a short-lived OAuth token for a
 * service account. This deployment holds no key for that account. Instead it proves
 * itself with the identity Vercel hands every invocation - a short-lived OIDC token in
 * the `x-vercel-oidc-token` header - exchanges that at Google's Security Token Service
 * for a federated token, and asks IAM to turn it into an access token for the sending
 * service account. Nothing long-lived exists to leak, and nothing is stored in the
 * repository or in an environment variable.
 *
 * The access token is cached for its hour, so a run of notifications exchanges once
 * instead of once per phone.
 *
 * The message carries both a notification (so Android draws it while the app is closed)
 * and data (so the app opens the visit when it is tapped).
 */
final class FcmPushSender implements PushSender
{
    private const SCOPE = 'https://www.googleapis.com/auth/firebase.messaging';

    /** The scope the federated token needs to be allowed to act as the account. */
    private const CLOUD_SCOPE = 'https://www.googleapis.com/auth/cloud-platform';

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

    /**
     * The access token for the sending service account, from the deployment's own
     * identity. Cached for the hour the token lives.
     */
    private function accessToken(): string
    {
        $cached = Cache::get('notifications.fcm.access_token');

        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $federated = $this->federatedToken();
        $token = $this->serviceAccountToken($federated);

        Cache::put('notifications.fcm.access_token', $token, 3000);

        return $token;
    }

    /**
     * Vercel's identity for this invocation, exchanged for a Google federated token.
     *
     * The identity is a JWT the platform puts on every invocation; it says which team,
     * project and environment is calling. Google's Security Token Service checks it
     * against the workload identity provider and answers with a token that speaks for
     * the pool rather than for any one person.
     */
    private function federatedToken(): string
    {
        $audience = (string) config('notifications.fcm.wif_audience', '');
        $identity = $this->identityToken();

        if ($audience === '' || (string) config('notifications.fcm.service_account', '') === '') {
            throw new RuntimeException('fcm_not_configured');
        }

        if ($identity === '') {
            // A send that runs outside any invocation has no identity to prove itself
            // with. It is a configuration fault, not a phone's fault, and it says so.
            throw new RuntimeException('fcm_no_identity');
        }

        $response = $this->http
            ->acceptJson()
            ->asJson()
            ->post('https://sts.googleapis.com/v1/token', [
                'audience' => $audience,
                'grantType' => 'urn:ietf:params:oauth:grant-type:token-exchange',
                'requestedTokenType' => 'urn:ietf:params:oauth:token-type:access_token',
                'scope' => self::CLOUD_SCOPE,
                'subjectTokenType' => 'urn:ietf:params:oauth:token-type:jwt',
                'subjectToken' => $identity,
            ]);

        if ($response->failed()) {
            throw new RuntimeException('fcm_sts_'.$response->status());
        }

        /** @var array<string, mixed> $body */
        $body = (array) $response->json();
        $token = (string) ($body['access_token'] ?? '');

        if ($token === '') {
            throw new RuntimeException('fcm_sts_no_token');
        }

        return $token;
    }

    /**
     * The federated token, turned into an access token for the sending service account.
     *
     * The binding on the service account is what allows this: the pool's principal may
     * act as it, and nothing else may.
     */
    private function serviceAccountToken(string $federated): string
    {
        $account = (string) config('notifications.fcm.service_account', '');

        $response = $this->http
            ->withToken($federated)
            ->acceptJson()
            ->asJson()
            ->post('https://iamcredentials.googleapis.com/v1/projects/-/serviceAccounts/'.$account.':generateAccessToken', [
                'scope' => [self::SCOPE],
                'lifetime' => '3600s',
            ]);

        if ($response->failed()) {
            throw new RuntimeException('fcm_impersonate_'.$response->status());
        }

        /** @var array<string, mixed> $body */
        $body = (array) $response->json();
        $token = (string) ($body['accessToken'] ?? '');

        if ($token === '') {
            throw new RuntimeException('fcm_impersonate_no_token');
        }

        return $token;
    }

    /**
     * The identity this invocation is handed, if it has one.
     */
    private function identityToken(): string
    {
        $header = '';

        if (app()->bound('request')) {
            $header = (string) request()->header('x-vercel-oidc-token', '');
        }

        if ($header !== '') {
            return $header;
        }

        return (string) (getenv('VERCEL_OIDC_TOKEN') ?: '');
    }
}
