<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The person's own picture, answered from one place.
 *
 * The row is the source: a file on the application's disk survives neither a deploy nor
 * a host without a public path, so the picture is served by a route whose query carries
 * the checksum. Changing the picture changes the URL, which is what makes every screen
 * draw the new one without a cache to clear.
 */
final class Avatars
{
    public static function urlFor(?string $userId): ?string
    {
        if ($userId === null || $userId === '') {
            return null;
        }

        $row = DB::table('user_avatars')->where('user_id', $userId)->first(['checksum']);

        return $row === null ? null : route('account.avatar', ['v' => substr((string) $row->checksum, 0, 12)]);
    }
}
