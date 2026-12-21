<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

/**
 * A doctor's face, for the patient choosing them.
 *
 * The picture itself is the one on the doctor's account, kept in its row; this route is
 * how somebody who is not that account sees it. It is public and versioned by the bytes,
 * like the centre's logo, because the marketplace draws it before a patient signs in.
 */
final class DoctorPhotoController extends Controller
{
    public function show(string $doctor): Response
    {
        $userId = DB::table('doctor_profiles')->where('id', $doctor)->value('user_id');

        abort_if($userId === null, 404);

        // The account's own upload writes `user_photos`; the centre's upload writes
        // `user_avatars`. Either is this doctor's face, so both are read rather than
        // leaving a doctor whose picture came through the app looking faceless here.
        $row = DB::table('user_photos')->where('user_id', (string) $userId)->first()
            ?? DB::table('user_avatars')->where('user_id', (string) $userId)->first();

        abort_if($row === null, 404);

        /** @var array<string, mixed> $photo */
        $photo = (array) $row;

        return response((string) base64_decode((string) $photo['bytes_base64'], true), 200, [
            'Content-Type' => (string) $photo['mime_type'],
            'Content-Length' => (string) $photo['byte_size'],
            // The URL changes when the picture does, so a cached copy is right - and a
            // day, not a year, is how long a copy outlives the picture being replaced.
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }
}
