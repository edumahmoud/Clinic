<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Authorization\ProviderAccess;
use App\Http\Controllers\Concerns\RecordsAudit;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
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

        $request->validate(['logo' => ['required', 'image', 'max:2048']]);

        $file = $request->file('logo');

        if (! $file instanceof UploadedFile) {
            return response()->json(['reason' => 'logo_missing'], 422);
        }

        $bytes = (string) file_get_contents((string) $file->getRealPath());
        $now = now();

        DB::table('provider_logos')->updateOrInsert(
            ['provider_id' => $provider],
            [
                'id' => (string) Str::uuid(),
                'mime_type' => (string) $file->getMimeType(),
                'byte_size' => strlen($bytes),
                'bytes_base64' => base64_encode($bytes),
                'checksum' => hash('sha256', $bytes),
                'updated_at' => $now,
                'created_at' => $now,
            ],
        );

        $this->audit($request, $provider, 'provider.logo_replaced', 'provider', $provider, [], [
            'checksum' => hash('sha256', $bytes),
        ]);

        return response()->json(['logo_url' => '/api/v1/providers/'.$provider.'/logo']);
    }

    public function show(string $provider): Response
    {
        $row = DB::table('provider_logos')->where('provider_id', $provider)->first();

        if ($row === null) {
            throw new NotFoundHttpException(__('errors.not_found.logo'));
        }

        /** @var array<string, mixed> $logo */
        $logo = (array) $row;

        return response((string) base64_decode((string) $logo['bytes_base64'], true), 200, [
            'Content-Type' => (string) $logo['mime_type'],
            'Content-Length' => (string) $logo['byte_size'],
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }
}
