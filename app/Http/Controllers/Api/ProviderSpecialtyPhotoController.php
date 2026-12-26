<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Media\UploadedImage;
use App\Authorization\ProviderAccess;
use App\Http\Controllers\Concerns\RecordsAudit;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * A picture for each specialty the centre works in.
 *
 * The patient picking a specialty reads a name and, when the centre gave one, a picture.
 * The bytes live in `specialty_photos`, one row per specialty, and the URL carries their
 * checksum - so replacing the picture replaces the address, and no screen draws the old one.
 */
final class ProviderSpecialtyPhotoController extends Controller
{
    use RecordsAudit;

    public function store(Request $request, string $provider, string $specialty): JsonResponse
    {
        $this->authorise($request, $provider);
        $this->requireSpecialty($provider, $specialty);

        $request->validate([
            'photo' => ['required', 'image', 'mimes:jpeg,jpg,png,webp', 'max:2048'],
        ]);

        $file = $request->file('photo');

        if ($file === null) {
            throw ValidationException::withMessages(['photo' => 'photo_required']);
        }

        $bytes = file_get_contents($file->getRealPath());

        // One format on the way in: whatever the phone sent, the row keeps WebP, and the
        // answer says image/webp so every reader decodes the same thing.
        $image = UploadedImage::webp($bytes, (string) ($file->getMimeType() ?: 'image/jpeg'));
        $bytes = $image['bytes'];


        if (! is_string($bytes) || $bytes === '') {
            return response()->json(['reason' => 'photo_not_stored'], 500);
        }

        $now = now();
        $checksum = hash('sha256', $bytes);

        DB::table('specialty_photos')->upsert([[
            'id' => (string) Str::uuid(),
            'provider_id' => $provider,
            'specialty_id' => $specialty,
            'mime_type' => $image['mime_type'],
            'byte_size' => strlen($bytes),
            'bytes_base64' => base64_encode($bytes),
            'checksum' => $checksum,
            'created_at' => $now,
            'updated_at' => $now,
        ]], ['specialty_id'], ['mime_type', 'byte_size', 'bytes_base64', 'checksum', 'updated_at']);

        $path = route('specialties.photo.show', ['specialty' => $specialty, 'v' => substr($checksum, 0, 12)], false);

        $this->audit($request, $provider, 'specialty.photo_updated', 'specialty', $specialty, [], ['photo_url' => $path]);

        return response()->json(['specialty_id' => $specialty, 'photo_url' => $path]);
    }

    public function destroy(Request $request, string $provider, string $specialty): JsonResponse
    {
        $this->authorise($request, $provider);
        $this->requireSpecialty($provider, $specialty);

        DB::table('specialty_photos')->where('specialty_id', $specialty)->delete();

        $this->audit($request, $provider, 'specialty.photo_removed', 'specialty', $specialty, [], []);

        return response()->json(['specialty_id' => $specialty, 'photo_url' => null]);
    }

    private function authorise(Request $request, string $provider): void
    {
        /** @var User $user */
        $user = $request->user();

        abort_unless(
            (new ProviderAccess((string) $user->id))->hasRole($provider, 'provider_supervisor'),
            403,
            'supervisor_required',
        );
    }

    private function requireSpecialty(string $provider, string $specialty): void
    {
        $exists = DB::table('specialties')
            ->where('provider_id', $provider)
            ->where('id', $specialty)
            ->exists();

        abort_unless($exists, 404);
    }
}
