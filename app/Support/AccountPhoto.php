<?php

declare(strict_types=1);

namespace App\Support;

/**
 * The account's own picture, addressed from the row that holds it.
 *
 * The address used to be read back from `users.photo_url`, a column an older build may
 * have written in another shape - a path on a disk the host does not serve, or a route
 * that no longer answers. The row is the truth: if the account has a picture, the
 * address is built from it now, and if it has none the answer is null rather than a link
 * the browser would draw as a broken image.
 */
final class AccountPhoto
{
    public static function urlFor(?string $userId): ?string
    {
        $version = MemberPhoto::version($userId);

        if ($version === null) {
            return null;
        }

        // Relative: the browser talks to the web app's own origin, which forwards the
        // request with the session.
        return route('me.photo.show', ['v' => $version], false);
    }
}
