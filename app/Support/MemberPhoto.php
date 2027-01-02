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
        $row = self::source($userId);

        if ($row === null) {
            return null;
        }

        $checksum = $row['checksum'] ?? null;

        if (is_string($checksum) && $checksum !== '') {
            return substr($checksum, 0, 12);
        }

        $stamp = $row['updated_at'] ?? null;

        return is_string($stamp) ? substr(hash('sha256', $stamp), 0, 12) : null;
    }

    /**
     * The row the picture is actually served from, whichever door wrote it.
     *
     * The account's own upload writes `user_photos`; the centre's upload of a doctor's
     * face writes `user_avatars`. The address carries a version of *this* row, because a
     * version taken from the other one does not change when the served picture does -
     * and a picture whose address does not change is the old picture, out of a cache,
     * for as long as the cache says.
     *
     * @return array<string, mixed>|null
     */
    public static function source(?string $userId): ?array
    {
        if ($userId === null || $userId === '') {
            return null;
        }

        $row = DB::table('user_photos')->where('user_id', $userId)->first()
            ?? DB::table('user_avatars')->where('user_id', $userId)->first();

        if ($row !== null) {
            return (array) $row;
        }

        // A patient's picture is written to `patient_photos` by the app, and it is the
        // same person's face: the account's own door has to answer it too, or the one
        // picture a patient uploads is the one address that expires.
        $patientPhoto = DB::table('patient_photos as pp')
            ->join('patients as p', 'p.id', '=', 'pp.patient_id')
            ->where('p.user_id', $userId)
            ->first(['pp.patient_id', 'pp.mime_type', 'pp.byte_size', 'pp.updated_at']);

        return $patientPhoto === null ? null : (array) $patientPhoto;
    }

    /** The address a member's face is drawn from, or null when they have none. */
    public static function urlFor(string $providerId, string $membershipId, ?string $userId): ?string
    {
        $version = self::version($userId);

        if ($version === null) {
            return null;
        }

        // Relative, like every other address the API hands a screen: the browser draws
        // through the web app's own origin, and an address that names the API's host
        // bakes in whichever host built it.
        return route('providers.members.photo.show', [
            'provider' => $providerId,
            'membership' => $membershipId,
            'v' => $version,
        ], false);
    }
}
