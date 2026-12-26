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
 * A picture for each service the centre sells.
 *
 * The patient choosing a visit reads a name, a price and a picture; the picture is what
 * makes one row of the app look different from the next. The bytes live in
 * `service_photos`, one row per service, and the URL the catalogue publishes carries their
 * checksum - so replacing the picture replaces the address, and no screen draws the old one.
 */
final class ProviderServicePhotoController extends Controller
{
    use RecordsAudit;

    public function store(Request $request, string $provider, string $service): JsonResponse
    {
        $this->authorise($request, $provider);
        $this->requireService($provider, $service);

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

        DB::table('service_photos')->upsert([[
            'id' => (string) Str::uuid(),
            'provider_id' => $provider,
            'provider_service_id' => $service,
            'mime_type' => $image['mime_type'],
            'byte_size' => strlen($bytes),
            'bytes_base64' => base64_encode($bytes),
            'checksum' => $checksum,
            'created_at' => $now,
            'updated_at' => $now,
        ]], ['provider_service_id'], ['mime_type', 'byte_size', 'bytes_base64', 'checksum', 'updated_at']);

        $path = route('services.photo.show', ['service' => $service, 'v' => substr($checksum, 0, 12)], false);

        $this->audit($request, $provider, 'service.photo_updated', 'provider_service', $service, [], ['photo_url' => $path]);

        return response()->json(['service_id' => $service, 'photo_url' => $path]);
    }

    public function destroy(Request $request, string $provider, string $service): JsonResponse
    {
        $this->authorise($request, $provider);
        $this->requireService($provider, $service);

        DB::table('service_photos')->where('provider_service_id', $service)->delete();

        $this->audit($request, $provider, 'service.photo_removed', 'provider_service', $service, [], []);

        return response()->json(['service_id' => $service, 'photo_url' => null]);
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

    private function requireService(string $provider, string $service): void
    {
        $exists = DB::table('provider_services')
            ->where('provider_id', $provider)
            ->where('id', $service)
            ->exists();

        abort_unless($exists, 404);
    }
}
