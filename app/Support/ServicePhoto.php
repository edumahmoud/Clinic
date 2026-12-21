<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * A service's picture, answered from one place.
 *
 * The row is the source, and the URL carries the checksum of the bytes: a picture that
 * changes changes its address, so the dashboard, the marketplace and the app all draw
 * the new one without a cache to clear.
 */
final class ServicePhoto
{
    public static function urlFor(?string $serviceId): ?string
    {
        if ($serviceId === null || $serviceId === '') {
            return null;
        }

        $checksum = DB::table('service_photos')
            ->where('provider_service_id', $serviceId)
            ->value('checksum');

        return is_string($checksum)
            ? route('services.photo.show', ['service' => $serviceId, 'v' => substr($checksum, 0, 12)], false)
            : null;
    }
}
