<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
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
