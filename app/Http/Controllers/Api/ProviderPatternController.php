<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Authorization\ProviderAccess;
use App\Http\Controllers\Concerns\RecordsAudit;
use App\Http\Controllers\Controller;
use App\Media\UploadedImage;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The centre's pattern, as the one URL its surfaces load.
 *
 * Same shape as the logo: the bytes live in the row, the address carries their checksum,
 * so a replaced pattern is a changed address and no screen has to be told to refresh.
 * A centre with no pattern answers null and the header keeps its flat colour.
 */
final class ProviderPatternController extends Controller
{
    use RecordsAudit;

    public function store(Request $request, string $provider): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        abort_unless(
            (new ProviderAccess((string) $user->id))->hasRole($provider, 'provider_supervisor'),
            403,
            'supervisor_required',
        );

        // A texture is a picture like any other: an image, up to the same two megabytes.
        $request->validate(['pattern' => ['required', 'image', 'max:2048']]);

        $file = $request->file('pattern');

        if (! $file instanceof UploadedFile) {
            return response()->json(['reason' => 'pattern_missing'], 422);
        }

        $bytes = (string) file_get_contents((string) $file->getRealPath());
        $image = UploadedImage::webp($bytes, (string) ($file->getMimeType() ?: 'image/jpeg'));
        $bytes = $image['bytes'];
        $now = now();

        DB::table('provider_patterns')->updateOrInsert(
            ['provider_id' => $provider],
            [
                'id' => (string) Str::uuid(),
                'mime_type' => $image['mime_type'],
                'byte_size' => strlen($bytes),
                'bytes_base64' => base64_encode($bytes),
                'checksum' => hash('sha256', $bytes),
                'updated_at' => $now,
                'created_at' => $now,
            ],
        );

        $this->audit($request, $provider, 'provider.pattern_replaced', 'provider', $provider, [], [
            'checksum' => hash('sha256', $bytes),
        ]);

        return response()->json([
            'pattern_url' => '/api/v1/providers/'.$provider.'/pattern',
        ]);
    }

    public function show(string $provider): Response
    {
        $row = DB::table('provider_patterns')->where('provider_id', $provider)->first();

        if ($row === null) {
            throw new NotFoundHttpException('pattern_not_found');
        }

        $bytes = (string) base64_decode((string) $row->bytes_base64, true);

        return response($bytes, 200, [
            'Content-Type' => (string) $row->mime_type,
            'Content-Length' => (string) strlen($bytes),
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }

    public function destroy(Request $request, string $provider): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        abort_unless(
            (new ProviderAccess((string) $user->id))->hasRole($provider, 'provider_supervisor'),
            403,
            'supervisor_required',
        );

        DB::table('provider_patterns')->where('provider_id', $provider)->delete();

        $this->audit($request, $provider, 'provider.pattern_removed', 'provider', $provider);

        return response()->json(['pattern_url' => null]);
    }
}
