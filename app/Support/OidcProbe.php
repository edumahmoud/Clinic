<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Temporary: what the deployment can see of Vercel's OIDC identity.
 *
 * It answers with the shape of the identity and never with the identity itself: whether
 * the token is there, how long it is, and the three claims that say who it speaks for.
 * The token is never returned, logged or stored.
 */
final class OidcProbe
{
    /**
     * @return array<string, mixed>
     */
    public static function report(Request $request): array
    {
        $header = (string) $request->header('x-vercel-oidc-token', '');
        $env = (string) (getenv('VERCEL_OIDC_TOKEN') ?: '');
        $file = (string) (getenv('VERCEL_OIDC_TOKEN_FILE') ?: '');
        $token = $header !== '' ? $header : $env;

        $claims = self::claims($token);

        $names = [];

        foreach (array_keys($_SERVER) as $key) {
            $key = (string) $key;

            if (stripos($key, 'oidc') !== false || stripos($key, 'vercel') !== false) {
                $names[] = $key;
            }
        }

        sort($names);

        return [
            'header_present' => $header !== '',
            'header_length' => strlen($header),
            'env_present' => $env !== '',
            'env_length' => strlen($env),
            'token_file' => $file !== '',
            'iss' => $claims['iss'] ?? null,
            'aud' => $claims['aud'] ?? null,
            'sub' => $claims['sub'] ?? null,
            'exp' => $claims['exp'] ?? null,
            'server_keys' => $names,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function claims(string $token): array
    {
        $parts = explode('.', $token);

        if (count($parts) < 2) {
            return [];
        }

        $json = base64_decode(strtr($parts[1], '-_', '+/'), true);

        if ($json === false) {
            return [];
        }

        $decoded = json_decode($json, true);

        return is_array($decoded) ? $decoded : [];
    }
}
