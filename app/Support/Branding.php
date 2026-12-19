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

    private static function stored(?string $providerId): ?string
    {
        if ($providerId === null || $providerId === '') {
            return null;
        }

        $path = DB::table('providers')->where('id', $providerId)->value('logo_path');

        return is_string($path) && $path !== '' ? asset('storage/'.ltrim($path, '/')) : null;
    }
}
