<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * A service's picture, as the one URL every surface loads.
 *
 * Public because an image widget loads a URL without a token, and versioned by the bytes
 * so a picture that changes is a picture every screen draws: the dashboard, the
 * marketplace the app reads, and the printed page.
 */
final class ServicePhotoController extends Controller
{
    public function show(string $service): Response
    {
        $row = DB::table('service_photos')->where('provider_service_id', $service)->first();

        if ($row === null) {
            throw new NotFoundHttpException(__('errors.not_found.photo'));
        }

        /** @var array<string, mixed> $photo */
        $photo = (array) $row;

        return response((string) base64_decode((string) $photo['bytes_base64'], true), 200, [
            'Content-Type' => (string) $photo['mime_type'],
            'Content-Length' => (string) $photo['byte_size'],
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }
}
