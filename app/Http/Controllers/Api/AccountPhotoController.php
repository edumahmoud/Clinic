<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Media\UploadedImage;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The account's own picture: one file, replaced in place.
 *
 * The same shape as a patient's picture - bytes in the row, one route that hands them
 * back - because a file on the application's disk is only reachable when the host gives
 * that disk a public path and keeps it between deploys, and a staff picture is personal
 * data that must not be fetchable by guessing a URL. Every route here is the signed-in
 * account's own: there is no id in the path, so no account can read another's face.
 */
final class AccountPhotoController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $user = $this->user($request);

        $request->validate([
            'photo' => ['required', 'image', 'mimes:jpeg,jpg,png,webp', 'max:2048'],
        ]);

        $file = $request->file('photo');

        if ($file === null) {
            throw ValidationException::withMessages(['photo' => 'photo_required']);
        }

        $bytes = (string) file_get_contents($file->getRealPath());

        // One format on the way in: whatever the phone sent, the row keeps WebP, and the
        // answer says image/webp so every reader decodes the same thing.
        $image = UploadedImage::webp($bytes, (string) ($file->getMimeType() ?: 'image/jpeg'));
        $bytes = $image['bytes'];

        if ($bytes === '') {
            return response()->json(['reason' => 'photo_not_stored'], 500);
        }

        $userId = (string) $user->id;
        $now = now();

        DB::table('user_photos')->upsert([[
            'id' => (string) Str::uuid(),
            'user_id' => $userId,
            'mime_type' => $image['mime_type'],
            'byte_size' => strlen($bytes),
            'bytes_base64' => base64_encode($bytes),
            // The bytes' own name: the address a screen draws carries it, so a replaced
            // picture is never the old one out of a cache.
            'checksum' => hash('sha256', $bytes),
            'created_at' => $now,
            'updated_at' => $now,
        ]], ['user_id'], ['mime_type', 'byte_size', 'bytes_base64', 'checksum', 'updated_at']);

        // The URL carries a version drawn from the bytes themselves, so a replaced
        // picture is never the old one out of a cache.
        $path = route('me.photo.show', ['v' => substr(hash('sha256', $bytes), 0, 12)], false);

        DB::table('users')->where('id', $userId)->update([
            'photo_url' => $path,
            'updated_at' => $now,
        ]);

        return response()->json(['photo_url' => $path]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $user = $this->user($request);

        DB::table('user_photos')->where('user_id', (string) $user->id)->delete();

        DB::table('users')->where('id', (string) $user->id)->update([
            'photo_url' => null,
            'updated_at' => now(),
        ]);

        return response()->json(['photo_url' => null]);
    }

    /**
     * The bytes, to the account they belong to.
     *
     * Private, not public: the picture is the person's, and the route answers only for
     * the signed-in account. The version in the URL is what makes a replaced picture
     * safe to cache for a day.
     */
    public function show(Request $request): Response
    {
        $user = $this->user($request);

        // The account's own upload writes `user_photos`; the centre's upload of a
        // doctor's face writes `user_avatars`. Either is this person's picture.
        $row = DB::table('user_photos')->where('user_id', (string) $user->id)->first()
            ?? DB::table('user_avatars')->where('user_id', (string) $user->id)->first()
            // The app writes a patient's picture to `patient_photos`; it is this
            // account's own face, so this door answers it without a token in the URL.
            ?? DB::table('patient_photos as pp')
                ->join('patients as p', 'p.id', '=', 'pp.patient_id')
                ->where('p.user_id', (string) $user->id)
                ->first(['pp.mime_type', 'pp.byte_size', 'pp.bytes_base64']);

        if ($row === null) {
            throw new NotFoundHttpException(__('errors.not_found.photo'));
        }

        /** @var array<string, mixed> $photo */
        $photo = (array) $row;

        return response((string) base64_decode((string) $photo['bytes_base64'], true), 200, [
            'Content-Type' => (string) $photo['mime_type'],
            'Content-Length' => (string) $photo['byte_size'],
            'Cache-Control' => 'private, max-age=86400',
        ]);
    }

    private function user(Request $request): User
    {
        $user = $request->user();

        abort_unless($user instanceof User, 401);

        return $user;
    }
}
