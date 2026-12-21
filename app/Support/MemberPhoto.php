<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * A member of staff's face, addressed for somebody who may see the team.
 *
 * A doctor's picture has its own public address, because the marketplace draws it before
 * a patient signs in. Everybody else's picture is the account's own, and the account's
 * route answers only the account itself - so a team list that read it drew initials where
 * a receptionist had uploaded a face. This is the address the team list draws instead: it
 * names the membership, asks the caller for the staff capability, and carries a version
 * taken from the picture, so a replaced face is never the old one out of a cache.
 */
final class MemberPhoto
{
    /**
     * The version of this account's picture, whichever door wrote it.
     *
     * The centre's upload keeps a checksum of the bytes; the account's own upload keeps
     * only the moment it was replaced. Either way the address changes when the picture
     * does, which is the whole point of carrying it.
     */
    public static function version(?string $userId): ?string
    {
        if ($userId === null || $userId === '') {
            return null;
        }

        $checksum = DB::table('user_avatars')->where('user_id', $userId)->value('checksum');

        if (is_string($checksum) && $checksum !== '') {
            return substr($checksum, 0, 12);
        }

        $stamp = DB::table('user_photos')->where('user_id', $userId)->value('updated_at');

        return is_string($stamp) ? substr(hash('sha256', $stamp), 0, 12) : null;
    }

    /** The address a member's face is drawn from, or null when they have none. */
    public static function urlFor(string $providerId, string $membershipId, ?string $userId): ?string
    {
        $version = self::version($userId);

        if ($version === null) {
            return null;
        }

        return route('providers.members.photo.show', [
            'provider' => $providerId,
            'membership' => $membershipId,
            'v' => $version,
        ]);
    }
}
