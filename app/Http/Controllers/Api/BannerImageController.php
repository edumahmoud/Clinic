<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

/**
 * A banner's picture, for the home screen.
 *
 * Public and versioned by the bytes, like the centre's logo and a specialty's picture: an
 * image widget loads a URL, and the app draws this before the patient taps anything.
 */
final class BannerImageController extends Controller
{
    public function show(string $banner): Response
    {
        $row = DB::table('provider_banners')
            ->where('id', $banner)
            ->whereNotNull('image_bytes_base64')
            ->first();

        abort_if($row === null, 404);

        /** @var array<string, mixed> $bannerRow */
        $bannerRow = (array) $row;

        return response((string) base64_decode((string) $bannerRow['image_bytes_base64'], true), 200, [
            'Content-Type' => (string) $bannerRow['image_mime'],
            'Content-Length' => (string) $bannerRow['image_bytes'],
            // The URL carries the checksum, so a copy may live a day and a replaced
            // picture is a different address.
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }
}
