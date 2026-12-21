<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Which addresses may say who the client is.
 *
 * A request that arrives through a proxy carries the client's address in a header, and
 * that header is only worth reading when the proxy in front wrote it. Naming the proxies
 * is the safe answer; on Vercel the platform is the only way in, so there the forwarded
 * header is the client's own address and the platform is trusted by default - without it
 * every visitor shares the address of the function, and one shared bucket turns a limit
 * meant for one client into a door that closes on everybody.
 *
 * TRUSTED_PROXIES still wins when it is set, so another host can name its own proxies
 * without a code change.
 */
final class TrustedProxies
{
    /**
     * The value to hand to `trustProxies(at:)`.
     *
     * @return string|array<int, string>
     */
    public static function at(?string $configured, bool $behindPlatformProxy): string|array
    {
        $configured = trim((string) $configured);

        if ($configured !== '') {
            if ($configured === '*') {
                return '*';
            }

            return array_values(array_filter(array_map('trim', explode(',', $configured))));
        }

        return $behindPlatformProxy ? '*' : [];
    }
}
