<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * One place answers "which logo", for the web, the sign-in screen and the emails.
 *
 * A centre that uploaded its own logo is the answer for that centre; otherwise the
 * platform's own file ships in the repository and is used as it is. Nothing is embedded
 * in a template, so replacing the file or the row changes every screen at once.
 */
final class Branding
{
    public const DEFAULT_LOGO = 'branding/itqan-logo.png';

    public const DEFAULT_ICON = 'branding/itqan-icon.png';

    public static function logoUrl(?string $providerId = null): string
    {
        return self::stored($providerId) ?? asset(self::DEFAULT_LOGO);
    }

    /** The square mark a favicon or a launcher icon needs. */
    public static function iconUrl(?string $providerId = null): string
    {
        return self::stored($providerId) ?? asset(self::DEFAULT_ICON);
    }

    /**
     * The centre's own logo, versioned by the bytes it holds.
     *
     * The row is the source: a file on the application's disk survives neither a deploy
     * nor a host without a public disk, so the logo is served from a route whose query
     * carries the checksum. Changing the logo changes the URL, which is what makes every
     * screen - the web, the sign-in page, the app and the reports - show the new one
     * without a cache to clear.
     */
    private static function stored(?string $providerId): ?string
    {
        if ($providerId === null || $providerId === '') {
            return null;
        }

        $row = DB::table('provider_logos')
            ->where('provider_id', $providerId)
            ->first(['checksum']);

        if ($row !== null) {
            return url('/api/v1/providers/'.$providerId.'/logo?v='.substr((string) $row->checksum, 0, 12));
        }

        $path = DB::table('providers')->where('id', $providerId)->value('logo_path');

        return is_string($path) && $path !== '' ? asset('storage/'.ltrim($path, '/')) : null;
    }
}
