<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * A doctor's face, addressed by the doctor profile and versioned by the bytes.
 *
 * The same shape a service's picture and the centre's logo use: the URL changes when the
 * picture does, so a cached copy is right, and a doctor with no picture gets null rather
 * than a link that would 404.
 */
final class DoctorPhoto
{
    public static function urlFor(?string $doctorProfileId): ?string
    {
        if ($doctorProfileId === null || $doctorProfileId === '') {
            return null;
        }

        $userId = DB::table('doctor_profiles')->where('id', $doctorProfileId)->value('user_id');

        if (! is_string($userId)) {
            return null;
        }

        $checksum = DB::table('user_avatars')->where('user_id', $userId)->value('checksum');

        return is_string($checksum)
            ? route('doctors.photo.show', ['doctor' => $doctorProfileId, 'v' => substr($checksum, 0, 12)])
            : null;
    }
}
