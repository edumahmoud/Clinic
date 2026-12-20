<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\RecordsAudit;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\ProviderCatalogue;
use App\Support\BranchProfile;
use App\Support\ServicePhoto;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * The clinic's own catalogue: branches, services, offerings, a doctor's weekly
 * schedule and the slots generated from it.
 *
 * Reaching these methods means the caller is an active member (`provider.access`)
 * and holds the `staff` capability or is the supervisor (`provider.staff`). The
 * rules below are per endpoint rather than in FormRequests, because each shape is
 * small and different.
 */
final class ProviderCatalogueController extends Controller
{
    use RecordsAudit;

    public function __construct(private readonly ProviderCatalogue $catalogue) {}

    public function storeBranch(Request $request, string $provider): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:40'],
            'name' => ['required', 'string', 'max:255'],
            'address_line' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:32'],
            'opening_hours' => ['nullable', 'array'],
            'opening_hours.*' => ['nullable', 'string', 'max:64'],
            'city' => ['nullable', 'string', 'max:120'],
            'country_code' => ['nullable', 'string', 'size:2'],
            'timezone' => ['nullable', 'string', 'max:64'],
            'status' => ['nullable', 'in:active,suspended,closed'],
        ]);

        return $this->attempt(function () use ($request, $provider, $data): JsonResponse {
            $branchId = $this->catalogue->createBranch($provider, $data);

            $this->audit($request, $provider, 'branch.created', 'branch', $branchId, [], $data);

            return response()->json(['branch_id' => $branchId], 201);
        });
    }

    public function updateBranch(Request $request, string $provider, string $branch): JsonResponse
    {
        $data = $request->validate([
            'code' => ['sometimes', 'string', 'max:40'],
            'name' => ['sometimes', 'string', 'max:255'],
            'address_line' => ['sometimes', 'nullable', 'string', 'max:255'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:32'],
            'opening_hours' => ['sometimes', 'nullable', 'array'],
            'opening_hours.*' => ['sometimes', 'nullable', 'string', 'max:64'],
            'city' => ['sometimes', 'nullable', 'string', 'max:120'],
            'country_code' => ['sometimes', 'string', 'size:2'],
            'timezone' => ['sometimes', 'string', 'max:64'],
            'status' => ['sometimes', 'in:active,suspended,closed'],
        ]);

        return $this->attempt(function () use ($request, $provider, $branch, $data): JsonResponse {
            $before = $this->snapshot('branches', $provider, $branch, self::BRANCH_COLUMNS);

            $this->catalogue->updateBranch($provider, $branch, $data);

            $after = $this->snapshot('branches', $provider, $branch, self::BRANCH_COLUMNS);

            $this->audit($request, $provider, 'branch.updated', 'branch', $branch, $before, $after);

            return response()->json(['branch_id' => $branch, 'updated' => true]);
        });
    }

    public function storeService(Request $request, string $provider): JsonResponse
    {
        $data = $request->validate([
            'service_code' => ['required', 'string', 'max:40'],
            'category_id' => ['nullable', 'uuid'],
            'name_ar' => ['required', 'string', 'max:255'],
            'name_en' => ['required', 'string', 'max:255'],
            'description_ar' => ['nullable', 'string', 'max:2000'],
            'description_en' => ['nullable', 'string', 'max:2000'],
            'default_duration_minutes' => ['required', 'integer', 'min:5', 'max:480'],
            'status' => ['nullable', 'in:active,inactive'],
        ]);

        return $this->attempt(function () use ($request, $provider, $data): JsonResponse {
            $serviceId = $this->catalogue->createService($provider, $data);

            $this->audit($request, $provider, 'service.created', 'provider_service', $serviceId, [], $data);

            return response()->json(['service_id' => $serviceId], 201);
        });
    }

    public function updateService(Request $request, string $provider, string $service): JsonResponse
    {
        $data = $request->validate([
            'service_code' => ['sometimes', 'string', 'max:40'],
            'category_id' => ['sometimes', 'nullable', 'uuid'],
            'name_ar' => ['sometimes', 'string', 'max:255'],
            'name_en' => ['sometimes', 'string', 'max:255'],
            'description_ar' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'description_en' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'default_duration_minutes' => ['sometimes', 'integer', 'min:5', 'max:480'],
            'status' => ['sometimes', 'in:active,inactive'],
        ]);

        return $this->attempt(function () use ($request, $provider, $service, $data): JsonResponse {
            $before = $this->snapshot('provider_services', $provider, $service, self::SERVICE_COLUMNS);

            $this->catalogue->updateService($provider, $service, $data);

            $after = $this->snapshot('provider_services', $provider, $service, self::SERVICE_COLUMNS);

            $this->audit($request, $provider, 'service.updated', 'provider_service', $service, $before, $after);

            return response()->json(['service_id' => $service, 'updated' => true]);
        });
    }

    public function storeOffering(Request $request, string $provider): JsonResponse
    {
        $data = $request->validate([
            'branch_id' => ['nullable', 'uuid'],
            'doctor_profile_id' => ['required', 'uuid'],
            'provider_service_id' => ['required', 'uuid'],
            'booking_mode' => ['nullable', 'in:instant,approval'],
            'duration_minutes' => ['required', 'integer', 'min:5', 'max:480'],
            'price_minor' => ['required', 'integer', 'min:0'],
            'currency' => ['nullable', 'string', 'size:3'],
            'collection_policy' => ['nullable', 'in:online_required,pay_at_clinic,either'],
            'status' => ['nullable', 'in:active,inactive'],
        ]);

        return $this->attempt(function () use ($request, $provider, $data): JsonResponse {
            $offeringId = $this->catalogue->createOffering($provider, $data);

            $this->audit(
                $request,
                $provider,
                'offering.created',
                'offering',
                $offeringId,
                [],
                $data,
                isset($data['branch_id']) && is_string($data['branch_id']) ? $data['branch_id'] : null,
            );

            return response()->json(['offering_id' => $offeringId], 201);
        });
    }

    public function updateOffering(Request $request, string $provider, string $offering): JsonResponse
    {
        $data = $request->validate([
            'branch_id' => ['sometimes', 'nullable', 'uuid'],
            'booking_mode' => ['sometimes', 'in:instant,approval'],
            'duration_minutes' => ['sometimes', 'integer', 'min:5', 'max:480'],
            'price_minor' => ['sometimes', 'integer', 'min:0'],
            'currency' => ['sometimes', 'string', 'size:3'],
            'collection_policy' => ['sometimes', 'in:online_required,pay_at_clinic,either'],
            'status' => ['sometimes', 'in:active,inactive'],
        ]);

        return $this->attempt(function () use ($request, $provider, $offering, $data): JsonResponse {
            $before = $this->snapshot('doctor_service_branches', $provider, $offering, self::OFFERING_COLUMNS);

            $this->catalogue->updateOffering($provider, $offering, $data);

            $after = $this->snapshot('doctor_service_branches', $provider, $offering, self::OFFERING_COLUMNS);

            $this->audit($request, $provider, 'offering.updated', 'offering', $offering, $before, $after);

            return response()->json(['offering_id' => $offering, 'updated' => true]);
        });
    }

    public function publishSchedule(Request $request, string $provider, string $offering): JsonResponse
    {
        $data = $request->validate([
            'timezone' => ['nullable', 'string', 'max:64'],
            'rules' => ['required', 'array', 'min:1'],
            'rules.*.weekday' => ['required', 'integer', 'between:0,6'],
            'rules.*.local_start' => ['required', 'date_format:H:i'],
            'rules.*.local_end' => ['required', 'date_format:H:i'],
            'rules.*.break_start' => ['nullable', 'date_format:H:i'],
            'rules.*.break_end' => ['nullable', 'date_format:H:i'],
        ]);

        /** @var array<int, array<string, mixed>> $rules */
        $rules = $data['rules'];

        // H:i compares correctly as a string, and a rule whose window runs backwards
        // would be refused by the database anyway; this answers with a 422 instead.
        foreach ($rules as $rule) {
            if ((string) $rule['local_end'] <= (string) $rule['local_start']) {
                return response()->json(['reason' => 'rule_window_invalid'], 422);
            }
        }

        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $this->attempt(function () use ($request, $provider, $offering, $user, $data, $rules): JsonResponse {
            $result = $this->catalogue->publishSchedule(
                $provider,
                $offering,
                $user->id,
                (string) ($data['timezone'] ?? 'Africa/Cairo'),
                $rules,
            );

            // The rules themselves are the change, so they go in the entry: a schedule
            // that was republished is only explicable with what it was republished to.
            $this->audit($request, $provider, 'schedule.published', 'offering', $offering, [], [
                'timezone' => (string) ($data['timezone'] ?? 'Africa/Cairo'),
                'rules' => $rules,
            ]);

            return response()->json($result, 201);
        });
    }

    public function generateSlots(Request $request, string $provider, string $offering): JsonResponse
    {
        $data = $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        return $this->attempt(function () use ($request, $provider, $offering, $data): JsonResponse {
            $result = $this->catalogue->generateSlots($provider, $offering, (string) $data['from'], (string) $data['to']);

            $this->audit($request, $provider, 'slots.generated', 'offering', $offering, [], [
                'from' => (string) $data['from'],
                'to' => (string) $data['to'],
                'result' => $result,
            ]);

            return response()->json($result);
        });
    }

    /** The branch fields an audit entry keeps. */
    private const BRANCH_COLUMNS = ['code', 'name', 'address_line', 'city', 'country_code', 'timezone', 'status'];

    /** The service fields an audit entry keeps. */
    private const SERVICE_COLUMNS = ['service_code', 'name_ar', 'name_en', 'default_duration_minutes', 'status'];

    /** The offering fields an audit entry keeps. */
    private const OFFERING_COLUMNS = [
        'branch_id', 'booking_mode', 'duration_minutes', 'price_minor', 'currency', 'collection_policy', 'status',
    ];

    /**
     * One row's audited columns, read live. Empty when the row is already gone, which
     * is what a delete looks like from here.
     *
     * @param  array<int, string>  $columns
     * @return array<string, mixed>
     */
    private function snapshot(string $table, string $providerId, string $id, array $columns): array
    {
        $row = DB::table($table)->where('provider_id', $providerId)->where('id', $id)->first($columns);

        return $row === null ? [] : (array) $row;
    }

    /**
     * The catalogue also serves the reads the app already had; this keeps the new
     * writes next to them.
     */
    public function indexBranches(string $provider): JsonResponse
    {
        $branches = DB::table('branches')
            ->where('provider_id', $provider)
            ->orderBy('code')
            ->get(['id', 'code', 'name', 'address_line', 'city', 'phone', 'opening_hours', 'latitude', 'longitude', 'timezone', 'status']);

        return response()->json([
            'data' => $branches->map(static fn (object $row): array => BranchProfile::public($row))->all(),
        ]);
    }

    public function indexCategories(string $provider): JsonResponse
    {
        $categories = DB::table('service_categories as c')
            ->leftJoin('provider_services as s', function ($join): void {
                $join->on('s.category_id', '=', 'c.id')->where('s.status', '=', 'active');
            })
            ->where('c.provider_id', $provider)
            ->where('c.is_active', true)
            ->groupBy('c.id', 'c.name', 'c.sort_order')
            ->orderBy('c.sort_order')
            ->orderBy('c.name')
            ->get([
                'c.id',
                'c.name',
                'c.sort_order',
                DB::raw('COUNT(s.id) as services_count'),
            ]);

        return response()->json([
            'data' => $categories->map(static fn (object $row): array => [
                'id' => (string) ((array) $row)['id'],
                'name' => (string) ((array) $row)['name'],
                'sort_order' => (int) ((array) $row)['sort_order'],
                'services_count' => (int) ((array) $row)['services_count'],
            ])->all(),
        ]);
    }

    public function storeCategory(Request $request, string $provider): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        return $this->attempt(function () use ($request, $provider, $data): JsonResponse {
            $categoryId = $this->catalogue->createCategory($provider, $data);

            $this->audit($request, $provider, 'service_category.created', 'service_category', $categoryId, [], $data);

            return response()->json(['category_id' => $categoryId], 201);
        });
    }

    public function updateCategory(Request $request, string $provider, string $category): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:120'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:1000'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        return $this->attempt(function () use ($request, $provider, $category, $data): JsonResponse {
            $this->catalogue->updateCategory($provider, $category, $data);

            $this->audit($request, $provider, 'service_category.updated', 'service_category', $category, [], $data);

            return response()->json(['category_id' => $category, 'updated' => true]);
        });
    }

    /**
     * Everything the catalogue screen reads, in one answer: the services with the
     * classification they carry, the classifications themselves (hidden ones included,
     * because the screen that hides one is the screen that shows it), the centre's
     * specialities with the doctors behind each, and the doctors and branches an
     * offering is made of.
     */
    public function catalogue(string $provider): JsonResponse
    {
        $services = DB::table('provider_services')
            ->where('provider_id', $provider)
            ->orderBy('name_en')
            ->get([
                'id', 'service_code', 'name_ar', 'name_en', 'description_ar', 'description_en',
                'kind', 'default_duration_minutes', 'default_sessions', 'list_price_minor',
                'currency', 'category_id', 'status',
            ]);

        $categories = DB::table('service_categories')
            ->where('provider_id', $provider)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['id', 'name', 'sort_order', 'is_active']);

        $specialties = DB::table('specialties as sp')
            ->leftJoin('doctor_affiliations as a', function ($join) use ($provider): void {
                $join->on('a.specialty_id', '=', 'sp.id')
                    ->where('a.provider_id', '=', $provider)
                    ->where('a.status', '=', 'active');
            })
            ->where('sp.provider_id', $provider)
            ->groupBy('sp.id', 'sp.name', 'sp.sort_order', 'sp.is_active')
            ->orderBy('sp.sort_order')
            ->orderBy('sp.name')
            ->get([
                'sp.id', 'sp.name', 'sp.sort_order', 'sp.is_active',
                DB::raw('COUNT(DISTINCT a.doctor_profile_id) as doctors_count'),
            ]);

        $doctors = DB::table('doctor_affiliations as a')
            ->join('doctor_profiles as d', 'd.id', '=', 'a.doctor_profile_id')
            ->leftJoin('users as u', 'u.id', '=', 'd.user_id')
            ->leftJoin('specialties as sp', 'sp.id', '=', 'a.specialty_id')
            ->where('a.provider_id', $provider)
            ->where('a.status', 'active')
            ->orderBy('u.name')
            ->get(['d.id', 'u.name', 'sp.name as specialty']);

        $branches = DB::table('branches')
            ->where('provider_id', $provider)
            ->orderBy('code')
            ->get(['id', 'code', 'name', 'city', 'status']);

        return response()->json([
            'services' => $services->map(static fn (object $row): array => [
                'id' => (string) ((array) $row)['id'],
                'service_code' => (string) ((array) $row)['service_code'],
                'name_ar' => (string) ((array) $row)['name_ar'],
                'name_en' => (string) ((array) $row)['name_en'],
                'description_ar' => ((array) $row)['description_ar'],
                'description_en' => ((array) $row)['description_en'],
                'kind' => (string) ((array) $row)['kind'],
                'duration_minutes' => (int) ((array) $row)['default_duration_minutes'],
                'sessions' => ((array) $row)['default_sessions'] === null ? null : (int) ((array) $row)['default_sessions'],
                'price_minor' => ((array) $row)['list_price_minor'] === null ? null : (int) ((array) $row)['list_price_minor'],
                'currency' => (string) ((array) $row)['currency'],
                'category_id' => ((array) $row)['category_id'] === null ? null : (string) ((array) $row)['category_id'],
                'status' => (string) ((array) $row)['status'],
                'photo_url' => ServicePhoto::urlFor((string) ((array) $row)['id']),
            ])->all(),
            'categories' => $categories->map(static fn (object $row): array => [
                'id' => (string) ((array) $row)['id'],
                'name' => (string) ((array) $row)['name'],
                'sort_order' => (int) ((array) $row)['sort_order'],
                'is_active' => (bool) ((array) $row)['is_active'],
            ])->all(),
            'specialties' => $specialties->map(static fn (object $row): array => [
                'id' => (string) ((array) $row)['id'],
                'name' => (string) ((array) $row)['name'],
                'sort_order' => (int) ((array) $row)['sort_order'],
                'is_active' => (bool) ((array) $row)['is_active'],
                'doctors_count' => (int) ((array) $row)['doctors_count'],
            ])->all(),
            'doctors' => $doctors->map(static fn (object $row): array => [
                'id' => (string) ((array) $row)['id'],
                'name' => (string) (((array) $row)['name'] ?? ''),
                'specialty' => ((array) $row)['specialty'],
            ])->all(),
            'branches' => $branches->map(static fn (object $row): array => [
                'id' => (string) ((array) $row)['id'],
                'code' => (string) ((array) $row)['code'],
                'name' => (string) ((array) $row)['name'],
                'city' => ((array) $row)['city'],
                'status' => (string) ((array) $row)['status'],
            ])->all(),
        ]);
    }

    public function storeSpecialty(Request $request, string $provider): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $name = trim((string) $data['name']);

        if (DB::table('specialties')->where('provider_id', $provider)->where('name', $name)->exists()) {
            return response()->json(['reason' => 'specialty_exists'], 422);
        }

        $id = (string) Str::uuid();
        $now = now();

        DB::table('specialties')->insert([
            'id' => $id,
            'provider_id' => $provider,
            'name' => $name,
            'sort_order' => (int) ($data['sort_order'] ?? 0),
            'is_active' => (bool) ($data['is_active'] ?? true),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->audit($request, $provider, 'specialty.created', 'specialty', $id, [], ['name' => $name]);

        return response()->json(['specialty_id' => $id], 201);
    }

    public function updateSpecialty(Request $request, string $provider, string $specialty): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'min:2', 'max:120'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:1000'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $exists = DB::table('specialties')->where('provider_id', $provider)->where('id', $specialty)->exists();

        if (! $exists) {
            return response()->json(['reason' => 'specialty_not_found'], 404);
        }

        $update = [];

        if (array_key_exists('name', $data)) {
            $name = trim((string) $data['name']);
            $taken = DB::table('specialties')
                ->where('provider_id', $provider)
                ->where('name', $name)
                ->where('id', '<>', $specialty)
                ->exists();

            if ($taken) {
                return response()->json(['reason' => 'specialty_exists'], 422);
            }

            $update['name'] = $name;
        }

        if (array_key_exists('sort_order', $data)) {
            $update['sort_order'] = (int) $data['sort_order'];
        }

        if (array_key_exists('is_active', $data)) {
            $update['is_active'] = (bool) $data['is_active'];
        }

        if ($update === []) {
            return response()->json(['specialty_id' => $specialty, 'updated' => false]);
        }

        $update['updated_at'] = now();

        DB::table('specialties')->where('provider_id', $provider)->where('id', $specialty)->update($update);

        $this->audit($request, $provider, 'specialty.updated', 'specialty', $specialty, [], $update);

        return response()->json(['specialty_id' => $specialty, 'updated' => true]);
    }

    /** The picture a service shows in the catalogue and in the app. */
    public function storeServicePhoto(Request $request, string $provider, string $service): JsonResponse
    {
        $request->validate(['photo' => ['required', 'image', 'max:2048']]);

        $own = DB::table('provider_services')->where('provider_id', $provider)->where('id', $service)->exists();

        if (! $own) {
            return response()->json(['reason' => 'service_not_found'], 404);
        }

        $file = $request->file('photo');

        if (! $file instanceof UploadedFile) {
            return response()->json(['reason' => 'photo_missing'], 422);
        }

        $bytes = (string) file_get_contents((string) $file->getRealPath());
        $now = now();

        DB::table('service_photos')->updateOrInsert(
            ['provider_service_id' => $service],
            [
                'id' => (string) Str::uuid(),
                'provider_id' => $provider,
                'mime_type' => (string) $file->getMimeType(),
                'byte_size' => strlen($bytes),
                'bytes_base64' => base64_encode($bytes),
                'checksum' => hash('sha256', $bytes),
                'updated_at' => $now,
                'created_at' => $now,
            ],
        );

        return response()->json([
            'service_id' => $service,
            'photo_url' => ServicePhoto::urlFor($service),
        ]);
    }

    private function attempt(callable $work): JsonResponse
    {
        try {
            return $work();
        } catch (InvalidArgumentException $exception) {
            $reason = $exception->getMessage();
            $status = str_ends_with($reason, '_not_found') ? 404 : 422;

            return response()->json(['reason' => $reason], $status);
        }
    }
}
