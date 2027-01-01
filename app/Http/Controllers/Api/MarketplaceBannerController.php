<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * The pictures on the patient's home screen.
 *
 * Two things hide the carousel, and both are answered here rather than on the phone: the
 * centre's switch, and having nothing to show. `banners` is always a list, so a screen can
 * draw nothing without asking what a missing answer meant.
 */
final class MarketplaceBannerController extends Controller
{
    public function index(string $provider): JsonResponse
    {
        $enabled = DB::table('providers')->where('id', $provider)->value('banners_enabled');

        if ($enabled !== null && ! (bool) $enabled) {
            return response()->json(['provider_id' => $provider, 'enabled' => false, 'banners' => []]);
        }

        $now = now()->utc()->toDateTimeString();

        $rows = DB::table('provider_banners')
            ->where('provider_id', $provider)
            ->where('is_active', true)
            ->whereNotNull('image_bytes_base64')
            ->where(function ($query) use ($now): void {
                $query->whereNull('starts_at')->orWhere('starts_at', '<=', $now);
            })
            ->where(function ($query) use ($now): void {
                $query->whereNull('ends_at')->orWhere('ends_at', '>', $now);
            })
            ->orderBy('sort_order')
            ->orderBy('created_at')
            ->get()
            ->all();

        $banners = [];

        foreach ($rows as $row) {
            /** @var array<string, mixed> $banner */
            $banner = (array) $row;
            $banners[] = [
                'id' => (string) $banner['id'],
                'title' => $banner['title'] === null ? null : (string) $banner['title'],
                'image_url' => route('banners.image.show', [
                    'banner' => (string) $banner['id'],
                    'v' => substr((string) $banner['image_checksum'], 0, 12),
                ], false),
                'target' => [
                    'type' => (string) $banner['target_type'],
                    'id' => $banner['target_id'] === null ? null : (string) $banner['target_id'],
                ],
                'sort_order' => (int) $banner['sort_order'],
            ];
        }

        return response()->json([
            'provider_id' => $provider,
            'enabled' => true,
            'banners' => $banners,
        ]);
    }
}
