<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The picture on an ad, as the one URL the app loads.
 *
 * Public for the same reason a service's picture is: an image widget loads a URL without
 * a token. Versioned by the bytes, so a picture the manager replaces is a picture every
 * app draws.
 */
final class AdImageController extends Controller
{
    public function show(string $ad): Response
    {
        $row = DB::table('ads')->where('id', $ad)->first();

        if ($row === null) {
            throw new NotFoundHttpException(__('errors.not_found.photo'));
        }

        /** @var array<string, mixed> $adRow */
        $adRow = (array) $row;

        if ($adRow['bytes_base64'] === null) {
            throw new NotFoundHttpException(__('errors.not_found.photo'));
        }

        return response((string) base64_decode((string) $adRow['bytes_base64'], true), 200, [
            'Content-Type' => (string) ($adRow['mime_type'] ?? 'image/jpeg'),
            'Content-Length' => (string) ($adRow['byte_size'] ?? 0),
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }
}
