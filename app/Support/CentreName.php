<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * The centre's name, as the centre typed it.
 *
 * The name belongs to the deployment's own row, not to the code: one image serves a
 * centre, and the same code serves the next one. `CLINIC_NAME` still overrides it for a
 * deployment that has no row yet (a fresh database, a test), and when neither says
 * anything the screen shows a neutral word rather than a name nobody chose.
 */
final class CentreName
{
    private static ?string $resolved = null;

    public static function current(): string
    {
        if (self::$resolved !== null) {
            return self::$resolved;
        }

        $fromConfig = config('clinic.name');

        if (is_string($fromConfig) && trim($fromConfig) !== '') {
            return self::$resolved = trim($fromConfig);
        }

        $providerId = config('clinic.provider_id');
        $name = null;

        if (is_string($providerId) && $providerId !== '') {
            $name = DB::table('providers')->where('id', $providerId)->value('display_name');
        }

        if (! is_string($name) || trim($name) === '') {
            $name = DB::table('providers')->orderBy('created_at')->value('display_name');
        }

        if (is_string($name) && trim($name) !== '') {
            return self::$resolved = trim($name);
        }

        return self::$resolved = __('app.centre_fallback');
    }

    /** Tests and long-running workers change the row between requests. */
    public static function forget(): void
    {
        self::$resolved = null;
    }
}
