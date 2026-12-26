<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Authorization\ProviderAccess;
use App\Http\Controllers\Concerns\RecordsAudit;
use App\Http\Controllers\Controller;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * What the centre says on the app's home page.
 *
 * One ad is a picture, a line of words, a link and the days it runs. The manager writes
 * it here; the app draws whatever is running today, and nothing when none is. The picture
 * is kept in the row the way a service's picture is, so a deploy cannot take it away.
 */
final class ProviderAdController extends Controller
{
    use RecordsAudit;

    public function index(Request $request, string $provider): JsonResponse
    {
        $this->authorise($request, $provider);

        $rows = DB::table('ads')
            ->where('provider_id', $provider)
            ->orderByDesc('created_at')
            ->get(['id', 'title', 'body', 'link_url', 'starts_at', 'ends_at', 'status', 'position', 'checksum'])
            ->all();

        $now = now();

        return response()->json([
            'data' => array_map(static function (object $row) use ($now): array {
                /** @var array<string, mixed> $ad */
                $ad = (array) $row;

                return [
                    'id' => (string) $ad['id'],
                    'title' => (string) $ad['title'],
                    'body' => $ad['body'] === null ? null : (string) $ad['body'],
                    'link_url' => $ad['link_url'] === null ? null : (string) $ad['link_url'],
                    'starts_at' => $ad['starts_at'] === null ? null : (string) $ad['starts_at'],
                    'ends_at' => $ad['ends_at'] === null ? null : (string) $ad['ends_at'],
                    'status' => (string) $ad['status'],
                    'position' => (int) $ad['position'],
                    'image_url' => $ad['checksum'] === null
                        ? null
                        : route('marketplace.ads.image', [
                            'ad' => (string) $ad['id'],
                            'v' => substr((string) $ad['checksum'], 0, 12),
                        ], false),
                    // Whether the ad is on the app's home page right now, worked out once
                    // here so the console and the app cannot disagree about it.
                    'running' => $ad['status'] === 'active'
                        && ($ad['starts_at'] === null || (string) $ad['starts_at'] <= $now->toDateTimeString())
                        && ($ad['ends_at'] === null || (string) $ad['ends_at'] > $now->toDateTimeString()),
                ];
            }, $rows),
        ]);
    }

    public function store(Request $request, string $provider): JsonResponse
    {
        $this->authorise($request, $provider);

        $data = $this->validated($request);
        $now = now();
        $id = (string) Str::uuid();

        DB::table('ads')->insert([
            'id' => $id,
            'provider_id' => $provider,
            'title' => $data['title'],
            'body' => $data['body'],
            'link_url' => $data['link_url'],
            'starts_at' => $data['starts_at'],
            'ends_at' => $data['ends_at'],
            'status' => $data['status'],
            'position' => $data['position'],
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->audit($request, $provider, 'ad.created', 'ad', $id, [], ['title' => $data['title']]);

        return response()->json(['id' => $id], 201);
    }

    public function update(Request $request, string $provider, string $ad): JsonResponse
    {
        $this->authorise($request, $provider);
        $this->requireAd($provider, $ad);

        $data = $this->validated($request);

        DB::table('ads')->where('id', $ad)->where('provider_id', $provider)->update([
            'title' => $data['title'],
            'body' => $data['body'],
            'link_url' => $data['link_url'],
            'starts_at' => $data['starts_at'],
            'ends_at' => $data['ends_at'],
            'status' => $data['status'],
            'position' => $data['position'],
            'updated_at' => now(),
        ]);

        $this->audit($request, $provider, 'ad.updated', 'ad', $ad, [], ['title' => $data['title']]);

        return response()->json(['id' => $ad]);
    }

    public function destroy(Request $request, string $provider, string $ad): JsonResponse
    {
        $this->authorise($request, $provider);
        $this->requireAd($provider, $ad);

        DB::table('ads')->where('id', $ad)->where('provider_id', $provider)->delete();

        $this->audit($request, $provider, 'ad.removed', 'ad', $ad, [], []);

        return response()->json(['id' => $ad, 'deleted' => true]);
    }

    /** The picture on the ad: replaced whole, or cleared with an empty upload. */
    public function image(Request $request, string $provider, string $ad): JsonResponse
    {
        $this->authorise($request, $provider);
        $this->requireAd($provider, $ad);

        if ($request->boolean('clear')) {
            DB::table('ads')->where('id', $ad)->where('provider_id', $provider)->update([
                'mime_type' => null,
                'byte_size' => null,
                'bytes_base64' => null,
                'checksum' => null,
                'updated_at' => now(),
            ]);

            $this->audit($request, $provider, 'ad.image_removed', 'ad', $ad, [], []);

            return response()->json(['id' => $ad, 'image_url' => null]);
        }

        $request->validate([
            'photo' => ['required', 'image', 'mimes:jpeg,jpg,png,webp', 'max:4096'],
        ]);

        $file = $request->file('photo');

        if ($file === null) {
            throw ValidationException::withMessages(['photo' => 'photo_required']);
        }

        $bytes = file_get_contents($file->getRealPath());

        if (! is_string($bytes) || $bytes === '') {
            return response()->json(['reason' => 'photo_not_stored'], 500);
        }

        $checksum = hash('sha256', $bytes);

        DB::table('ads')->where('id', $ad)->where('provider_id', $provider)->update([
            'mime_type' => (string) ($file->getMimeType() ?: 'image/jpeg'),
            'byte_size' => strlen($bytes),
            'bytes_base64' => base64_encode($bytes),
            'checksum' => $checksum,
            'updated_at' => now(),
        ]);

        $path = route('marketplace.ads.image', ['ad' => $ad, 'v' => substr($checksum, 0, 12)], false);

        $this->audit($request, $provider, 'ad.image_updated', 'ad', $ad, [], ['image_url' => $path]);

        return response()->json(['id' => $ad, 'image_url' => $path]);
    }

    /**
     * The ad's own fields, as the manager's screen sends them.
     *
     * @return array{title: string, body: string|null, link_url: string|null, starts_at: string|null, ends_at: string|null, status: string, position: int}
     */
    private function validated(Request $request): array
    {
        /** @var array<string, mixed> $data */
        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'body' => ['nullable', 'string', 'max:300'],
            'link_url' => ['nullable', 'string', 'max:500'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'status' => ['nullable', 'in:active,paused'],
            'position' => ['nullable', 'integer', 'min:0', 'max:1000'],
        ]);

        $status = isset($data['status']) && is_string($data['status']) ? $data['status'] : 'active';

        return [
            'title' => trim((string) $data['title']),
            'body' => isset($data['body']) && is_string($data['body']) && trim($data['body']) !== ''
                ? trim($data['body'])
                : null,
            'link_url' => isset($data['link_url']) && is_string($data['link_url']) && trim($data['link_url']) !== ''
                ? trim($data['link_url'])
                : null,
            // A day the manager picks is stored as the moment it starts, in UTC: the
            // app compares it with the clock, so the shape has to be one number, not a
            // string two readers interpret differently.
            'starts_at' => isset($data['starts_at']) && is_string($data['starts_at']) && trim($data['starts_at']) !== ''
                ? CarbonImmutable::parse($data['starts_at'])->utc()->toDateTimeString()
                : null,
            'ends_at' => isset($data['ends_at']) && is_string($data['ends_at']) && trim($data['ends_at']) !== ''
                ? CarbonImmutable::parse($data['ends_at'])->utc()->toDateTimeString()
                : null,
            'status' => $status,
            'position' => isset($data['position']) ? (int) $data['position'] : 0,
        ];
    }

    private function requireAd(string $provider, string $ad): void
    {
        abort_unless(
            DB::table('ads')->where('id', $ad)->where('provider_id', $provider)->exists(),
            404,
        );
    }

    private function authorise(Request $request, string $provider): void
    {
        /** @var User $user */
        $user = $request->user();

        abort_unless(
            (new ProviderAccess((string) $user->id))->hasRole($provider, 'provider_supervisor'),
            403,
        );
    }
}
