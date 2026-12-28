<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Authorization\ProviderAccess;
use App\Http\Controllers\Concerns\RecordsAudit;
use App\Http\Controllers\Controller;
use App\Media\LogoTransparency;
use App\Media\UploadedImage;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The centre's logo, as the one URL every surface loads.
 *
 * The URL carries the checksum of the bytes, so a logo that changes changes its address
 * and no screen has to be told to refresh: the web, the sign-in page, the app and the
 * reports all read this route.
 */
final class ProviderLogoController extends Controller
{
    use RecordsAudit;

    /**
     * The centre's own logo, replaced by a supervisor.
     *
     * Same shape as the read above and as a service picture: the bytes live in the row,
     * the address carries their checksum, so every surface draws the new logo without
     * being told. Additive: the public read is untouched.
     */
    public function store(Request $request, string $provider): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        abort_unless(
            (new ProviderAccess((string) $user->id))->hasRole($provider, 'provider_supervisor'),
            403,
            'supervisor_required',
        );

        $request->validate([
            'logo' => ['required', 'image', 'max:2048'],
            // Whether to keep a second copy with the background taken out. The manager
            // decides at upload time, and the answer is yes unless they say otherwise: a
            // logo on a white card is the shape most logos arrive in.
            'transparent' => ['sometimes', 'boolean'],
        ]);

        $file = $request->file('logo');

        if (! $file instanceof UploadedFile) {
            return response()->json(['reason' => 'logo_missing'], 422);
        }

        $bytes = (string) file_get_contents((string) $file->getRealPath());

        // One format on the way in: whatever the phone sent, the row keeps WebP, and the
        // answer says image/webp so every reader decodes the same thing.
        $image = UploadedImage::webp($bytes, (string) ($file->getMimeType() ?: 'image/jpeg'));
        $bytes = $image['bytes'];

        // A logo drawn on white becomes a white square the moment it is put on a coloured
        // header, so the upload keeps a second copy with that background taken out - when
        // the manager asked for one. A PNG that was already transparent has nothing to
        // remove and gets no second copy either.
        $stripped = $request->boolean('transparent', true) ? LogoTransparency::strip($bytes) : null;

        $now = now();

        DB::table('provider_logos')->updateOrInsert(
            ['provider_id' => $provider],
            [
                'id' => (string) Str::uuid(),
                'mime_type' => $image['mime_type'],
                'byte_size' => strlen($bytes),
                'bytes_base64' => base64_encode($bytes),
                'checksum' => hash('sha256', $bytes),
                'transparent_bytes_base64' => $stripped === null ? null : base64_encode($stripped['bytes']),
                'transparent_mime_type' => $stripped === null ? null : $stripped['mime_type'],
                'transparent_checksum' => $stripped === null ? null : hash('sha256', $stripped['bytes']),
                'transparent_byte_size' => $stripped === null ? null : strlen($stripped['bytes']),
                'updated_at' => $now,
                'created_at' => $now,
            ],
        );

        $this->audit($request, $provider, 'provider.logo_replaced', 'provider', $provider, [], [
            'checksum' => hash('sha256', $bytes),
        ]);

        return response()->json([
            'logo_url' => '/api/v1/providers/'.$provider.'/logo',
            // The copy a coloured surface draws. Null when the upload needed no stripping,
            // and a screen that gets null draws the original.
            'logo_transparent_url' => $stripped === null ? null : '/api/v1/providers/'.$provider.'/logo?variant=transparent',
        ]);
    }

    public function show(Request $request, string $provider): Response
    {
        $row = DB::table('provider_logos')->where('provider_id', $provider)->first();

        if ($row === null) {
            return $this->storedFile($provider);
        }

        /** @var array<string, mixed> $logo */
        $logo = (array) $row;

        // The transparent copy when a coloured surface asks for it, and the original when
        // it does not - or when there was nothing to strip in the first place.
        $wantsTransparent = $request->query('variant') === 'transparent';
        $transparentBytes = $logo['transparent_bytes_base64'] ?? null;

        if ($wantsTransparent && is_string($transparentBytes) && $transparentBytes !== '') {
            $strippedBytes = (string) base64_decode($transparentBytes, true);

            return response($strippedBytes, 200, [
                'Content-Type' => (string) ($logo['transparent_mime_type'] ?? 'image/webp'),
                'Content-Length' => (string) strlen($strippedBytes),
                'Cache-Control' => 'public, max-age=86400',
            ]);
        }

        return response((string) base64_decode((string) $logo['bytes_base64'], true), 200, [
            'Content-Type' => (string) $logo['mime_type'],
            'Content-Length' => (string) $logo['byte_size'],
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }

    /**
     * A logo a build before the row wrote to the public disk.
     *
     * The address is the same one every surface already draws, so a centre that has not
     * replaced its logo since then keeps its face instead of losing it - and a deploy on
     * a host with no public disk loses nothing, because the new uploads live in the row.
     */
    private function storedFile(string $provider): Response
    {
        $path = DB::table('providers')->where('id', $provider)->value('logo_path');

        if (! is_string($path) || $path === '') {
            throw new NotFoundHttpException(__('errors.not_found.logo'));
        }

        $disk = Storage::disk('public');

        if (! $disk->exists($path)) {
            throw new NotFoundHttpException(__('errors.not_found.logo'));
        }

        $bytes = (string) $disk->get($path);
        $type = method_exists($disk, 'mimeType') ? (string) $disk->mimeType($path) : '';

        return response($bytes, 200, [
            'Content-Type' => $type === '' ? 'image/png' : $type,
            'Content-Length' => (string) strlen($bytes),
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }
}
