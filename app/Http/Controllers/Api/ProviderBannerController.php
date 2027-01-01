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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The pictures on the patient's home screen, from the centre's own console.
 *
 * A banner is written by the centre's manager: a picture, where a tap goes, the order it
 * sits in, and the window it is shown in. The switch beside them is the centre's - off
 * means every banner is hidden at once, whatever each one says about itself.
 */
final class ProviderBannerController extends Controller
{
    use RecordsAudit;

    /** Where a tap may go. A banner that opens nothing is the safe default. */
    private const TARGETS = ['none', 'doctor', 'offering'];

    public function index(Request $request, string $provider): JsonResponse
    {
        $this->authorise($request, $provider);

        $rows = DB::table('provider_banners')
            ->where('provider_id', $provider)
            ->orderBy('sort_order')
            ->orderByDesc('created_at')
            ->get()
            ->all();

        $banners = [];

        foreach ($rows as $row) {
            /** @var array<string, mixed> $banner */
            $banner = (array) $row;
            $banners[] = $this->shape($banner);
        }

        return response()->json([
            'enabled' => $this->enabled($provider),
            'banners' => $banners,
        ]);
    }

    public function store(Request $request, string $provider): JsonResponse
    {
        $this->authorise($request, $provider);

        $data = $request->validate([
            'title' => ['nullable', 'string', 'max:120'],
            'target_type' => ['nullable', 'string', 'in:'.implode(',', self::TARGETS)],
            'target_id' => ['nullable', 'uuid'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
        ]);

        $target = $this->target($provider, (string) ($data['target_type'] ?? 'none'), $data['target_id'] ?? null);
        $now = now();
        $id = (string) Str::uuid();

        DB::table('provider_banners')->insert([
            'id' => $id,
            'provider_id' => $provider,
            'title' => $data['title'] ?? null,
            'target_type' => $target['type'],
            'target_id' => $target['id'],
            'sort_order' => (int) ($data['sort_order'] ?? 0),
            'is_active' => true,
            'starts_at' => $data['starts_at'] ?? null,
            'ends_at' => $data['ends_at'] ?? null,
            'created_by_user_id' => $this->userId($request),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->audit($request, $provider, 'banner.created', 'banner', $id, [], [
            'title' => $data['title'] ?? null,
            'target' => $target,
        ]);

        /** @var array<string, mixed> $row */
        $row = (array) DB::table('provider_banners')->where('id', $id)->first();

        return response()->json($this->shape($row), 201);
    }

    public function update(Request $request, string $provider, string $banner): JsonResponse
    {
        $this->authorise($request, $provider);
        $this->requireBanner($provider, $banner);

        $data = $request->validate([
            'title' => ['sometimes', 'nullable', 'string', 'max:120'],
            'target_type' => ['sometimes', 'string', 'in:'.implode(',', self::TARGETS)],
            'target_id' => ['sometimes', 'nullable', 'uuid'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:10000'],
            'is_active' => ['sometimes', 'boolean'],
            'starts_at' => ['sometimes', 'nullable', 'date'],
            'ends_at' => ['sometimes', 'nullable', 'date'],
        ]);

        $change = [];

        if (array_key_exists('title', $data)) {
            $change['title'] = $data['title'];
        }

        if (array_key_exists('sort_order', $data)) {
            $change['sort_order'] = (int) $data['sort_order'];
        }

        if (array_key_exists('is_active', $data)) {
            $change['is_active'] = (bool) $data['is_active'];
        }

        if (array_key_exists('starts_at', $data)) {
            $change['starts_at'] = $data['starts_at'];
        }

        if (array_key_exists('ends_at', $data)) {
            $change['ends_at'] = $data['ends_at'];
        }

        if (array_key_exists('target_type', $data) || array_key_exists('target_id', $data)) {
            $target = $this->target(
                $provider,
                (string) ($data['target_type'] ?? 'none'),
                $data['target_id'] ?? null,
            );
            $change['target_type'] = $target['type'];
            $change['target_id'] = $target['id'];
        }

        if ($change !== []) {
            $change['updated_at'] = now();
            DB::table('provider_banners')->where('provider_id', $provider)->where('id', $banner)->update($change);
        }

        $this->audit($request, $provider, 'banner.updated', 'banner', $banner, [], $change);

        /** @var array<string, mixed> $row */
        $row = (array) DB::table('provider_banners')->where('id', $banner)->first();

        return response()->json($this->shape($row));
    }

    public function destroy(Request $request, string $provider, string $banner): JsonResponse
    {
        $this->authorise($request, $provider);
        $this->requireBanner($provider, $banner);

        DB::table('provider_banners')->where('provider_id', $provider)->where('id', $banner)->delete();

        $this->audit($request, $provider, 'banner.deleted', 'banner', $banner, [], []);

        return response()->json(['banner_id' => $banner, 'deleted' => true]);
    }

    public function image(Request $request, string $provider, string $banner): JsonResponse
    {
        $this->authorise($request, $provider);
        $this->requireBanner($provider, $banner);

        $request->validate([
            'photo' => ['required', 'image', 'mimes:jpeg,jpg,png,webp', 'max:2048'],
        ]);

        $file = $request->file('photo');

        if ($file === null) {
            throw ValidationException::withMessages(['photo' => 'photo_required']);
        }

        $bytes = (string) file_get_contents($file->getRealPath());
        $image = UploadedImage::webp($bytes, (string) ($file->getMimeType() ?: 'image/jpeg'));
        $bytes = $image['bytes'];

        if ($bytes === '') {
            return response()->json(['reason' => 'photo_not_stored'], 500);
        }

        $checksum = hash('sha256', $bytes);

        DB::table('provider_banners')->where('provider_id', $provider)->where('id', $banner)->update([
            'image_bytes_base64' => base64_encode($bytes),
            'image_mime' => $image['mime_type'],
            'image_bytes' => strlen($bytes),
            'image_checksum' => $checksum,
            'updated_at' => now(),
        ]);

        $url = route('banners.image.show', ['banner' => $banner, 'v' => substr($checksum, 0, 12)], false);

        $this->audit($request, $provider, 'banner.photo_updated', 'banner', $banner, [], ['image_url' => $url]);

        /** @var array<string, mixed> $row */
        $row = (array) DB::table('provider_banners')->where('id', $banner)->first();

        return response()->json($this->shape($row));
    }

    /**
     * The centre's switch: off hides every banner at once.
     */
    public function settings(Request $request, string $provider): JsonResponse
    {
        $this->authorise($request, $provider);

        $data = $request->validate(['enabled' => ['required', 'boolean']]);

        DB::table('providers')->where('id', $provider)->update([
            'banners_enabled' => (bool) $data['enabled'],
            'updated_at' => now(),
        ]);

        $this->audit($request, $provider, 'banners.switched', 'provider', $provider, [], [
            'enabled' => (bool) $data['enabled'],
        ]);

        return response()->json(['enabled' => (bool) $data['enabled']]);
    }

    /**
     * One banner as the console and the patient both read it.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function shape(array $row): array
    {
        $checksum = (string) ($row['image_checksum'] ?? '');

        return [
            'id' => (string) $row['id'],
            'title' => $row['title'] === null ? null : (string) $row['title'],
            'image_url' => $checksum === ''
                ? null
                : route('banners.image.show', ['banner' => (string) $row['id'], 'v' => substr($checksum, 0, 12)], false),
            'target' => [
                'type' => (string) $row['target_type'],
                'id' => $row['target_id'] === null ? null : (string) $row['target_id'],
            ],
            'sort_order' => (int) $row['sort_order'],
            'is_active' => (bool) $row['is_active'],
            'starts_at' => $row['starts_at'] === null ? null : (string) $row['starts_at'],
            'ends_at' => $row['ends_at'] === null ? null : (string) $row['ends_at'],
        ];
    }

    private function enabled(string $provider): bool
    {
        $value = DB::table('providers')->where('id', $provider)->value('banners_enabled');

        return $value === null ? true : (bool) $value;
    }

    /**
     * @return array{type: string, id: string|null}
     */
    private function target(string $provider, string $type, mixed $id): array
    {
        if ($type === 'none') {
            return ['type' => 'none', 'id' => null];
        }

        $targetId = is_string($id) ? $id : '';

        if ($targetId === '') {
            throw ValidationException::withMessages(['target_id' => 'target_required']);
        }

        $exists = $type === 'doctor'
            ? DB::table('doctor_affiliations')->where('provider_id', $provider)->where('doctor_profile_id', $targetId)->exists()
            : DB::table('doctor_service_branches')->where('provider_id', $provider)->where('id', $targetId)->exists();

        if (! $exists) {
            throw ValidationException::withMessages(['target_id' => 'target_not_found']);
        }

        return ['type' => $type, 'id' => $targetId];
    }

    private function requireBanner(string $provider, string $banner): void
    {
        $exists = DB::table('provider_banners')
            ->where('provider_id', $provider)
            ->where('id', $banner)
            ->exists();

        abort_unless($exists, 404);
    }

    private function userId(Request $request): ?string
    {
        /** @var User|null $user */
        $user = $request->user();

        return $user === null ? null : (string) $user->id;
    }

    private function authorise(Request $request, string $provider): void
    {
        /** @var User $user */
        $user = $request->user();

        abort_unless(
            (new ProviderAccess((string) $user->id))->hasRole($provider, 'provider_supervisor'),
            403,
            'supervisor_required',
        );
    }
}
