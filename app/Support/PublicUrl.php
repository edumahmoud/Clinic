<?php

declare(strict_types=1);

namespace App\Support;

/**
 * A URL a client can call, built the same way on every deployment.
 *
 * The API is served under a prefix that is not the same everywhere: `/api` on the
 * container, and nothing on the platform that rewrites `/api/v1` to `/v1` before the
 * request arrives. The application's own root already carries that prefix in
 * `APP_URL`, so the only correct answer is the root joined with the route's path - with
 * the path's copy of the prefix dropped when the root already ends with it. Joining
 * blindly produced `/api/api/v1/...`, and building from the request produced `http://`
 * behind a proxy that terminates TLS and dropped the prefix the client needs.
 */
final class PublicUrl
{
    public static function to(string $path): string
    {
        $base = rtrim((string) config('app.url'), '/');
        $relative = str_starts_with($path, '/') ? $path : '/'.$path;

        $basePath = parse_url($base, PHP_URL_PATH);
        $basePath = is_string($basePath) ? rtrim($basePath, '/') : '';

        // The root already says /api and the path says it again.
        if ($basePath !== '' && str_starts_with($relative, $basePath.'/')) {
            $relative = substr($relative, strlen($basePath));
        }

        return $base.$relative;
    }
}
