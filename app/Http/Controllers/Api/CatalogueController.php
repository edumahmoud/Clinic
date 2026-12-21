<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\ServicePhoto;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * The provider's bookable catalogue: its services and the offerings that make a
 * service bookable with a doctor at a branch.
 *
 * Reaching this method means the `provider.access` middleware already authorised
 * the tenant.
 */
final class CatalogueController extends Controller
{
    public function index(string $provider): JsonResponse
    {
        $services = DB::table('provider_services')
            ->where('provider_id', $provider)
            ->where('status', 'active')
            ->orderBy('name_en')
            ->get()
            ->map(static fn (object $row): array => [
                'id' => (string) ((array) $row)['id'],
                'service_code' => (string) ((array) $row)['service_code'],
                'name_ar' => (string) ((array) $row)['name_ar'],
                'name_en' => (string) ((array) $row)['name_en'],
                'default_duration_minutes' => (int) ((array) $row)['default_duration_minutes'],
                'photo_url' => ServicePhoto::urlFor((string) ((array) $row)['id']),
            ]);

        $offerings = DB::table('doctor_service_branches')
            ->where('provider_id', $provider)
            ->where('status', 'active')
            ->orderBy('created_at')
            ->get()
            ->map(static function (object $row): array {
                /** @var array<string, mixed> $offering */
                $offering = (array) $row;

                return [
                    'id' => (string) $offering['id'],
                    'service_id' => (string) $offering['provider_service_id'],
                    'doctor_profile_id' => (string) $offering['doctor_profile_id'],
                    'branch_id' => $offering['branch_id'] === null ? null : (string) $offering['branch_id'],
                    'booking_mode' => (string) $offering['booking_mode'],
                    'duration_minutes' => (int) $offering['duration_minutes'],
                    'price_minor' => $offering['price_minor'] === null ? null : (int) $offering['price_minor'],
                    'currency' => (string) $offering['currency'],
                    'collection_policy' => (string) $offering['collection_policy'],
                ];
            });

        return response()->json([
            'services' => $services,
            'offerings' => $offerings,
        ]);
    }
}
