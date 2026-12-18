<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\ProviderCatalogue;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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
    public function __construct(private readonly ProviderCatalogue $catalogue) {}

    public function storeBranch(Request $request, string $provider): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:40'],
            'name' => ['required', 'string', 'max:255'],
            'address_line' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:120'],
            'country_code' => ['nullable', 'string', 'size:2'],
            'timezone' => ['nullable', 'string', 'max:64'],
            'status' => ['nullable', 'in:active,suspended,closed'],
        ]);

        return $this->attempt(fn (): JsonResponse => response()->json([
            'branch_id' => $this->catalogue->createBranch($provider, $data),
        ], 201));
    }

    public function updateBranch(Request $request, string $provider, string $branch): JsonResponse
    {
        $data = $request->validate([
            'code' => ['sometimes', 'string', 'max:40'],
            'name' => ['sometimes', 'string', 'max:255'],
            'address_line' => ['sometimes', 'nullable', 'string', 'max:255'],
            'city' => ['sometimes', 'nullable', 'string', 'max:120'],
            'country_code' => ['sometimes', 'string', 'size:2'],
            'timezone' => ['sometimes', 'string', 'max:64'],
            'status' => ['sometimes', 'in:active,suspended,closed'],
        ]);

        return $this->attempt(function () use ($provider, $branch, $data): JsonResponse {
            $this->catalogue->updateBranch($provider, $branch, $data);

            return response()->json(['branch_id' => $branch, 'updated' => true]);
        });
    }

    public function storeService(Request $request, string $provider): JsonResponse
    {
        $data = $request->validate([
            'service_code' => ['required', 'string', 'max:40'],
            'name_ar' => ['required', 'string', 'max:255'],
            'name_en' => ['required', 'string', 'max:255'],
            'description_ar' => ['nullable', 'string', 'max:2000'],
            'description_en' => ['nullable', 'string', 'max:2000'],
            'default_duration_minutes' => ['required', 'integer', 'min:5', 'max:480'],
            'status' => ['nullable', 'in:active,inactive'],
        ]);

        return $this->attempt(fn (): JsonResponse => response()->json([
            'service_id' => $this->catalogue->createService($provider, $data),
        ], 201));
    }

    public function updateService(Request $request, string $provider, string $service): JsonResponse
    {
        $data = $request->validate([
            'service_code' => ['sometimes', 'string', 'max:40'],
            'name_ar' => ['sometimes', 'string', 'max:255'],
            'name_en' => ['sometimes', 'string', 'max:255'],
            'description_ar' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'description_en' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'default_duration_minutes' => ['sometimes', 'integer', 'min:5', 'max:480'],
            'status' => ['sometimes', 'in:active,inactive'],
        ]);

        return $this->attempt(function () use ($provider, $service, $data): JsonResponse {
            $this->catalogue->updateService($provider, $service, $data);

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

        return $this->attempt(fn (): JsonResponse => response()->json([
            'offering_id' => $this->catalogue->createOffering($provider, $data),
        ], 201));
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

        return $this->attempt(function () use ($provider, $offering, $data): JsonResponse {
            $this->catalogue->updateOffering($provider, $offering, $data);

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

        return $this->attempt(function () use ($provider, $offering, $user, $data, $rules): JsonResponse {
            $result = $this->catalogue->publishSchedule(
                $provider,
                $offering,
                $user->id,
                (string) ($data['timezone'] ?? 'Africa/Cairo'),
                $rules,
            );

            return response()->json($result, 201);
        });
    }

    public function generateSlots(Request $request, string $provider, string $offering): JsonResponse
    {
        $data = $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        return $this->attempt(fn (): JsonResponse => response()->json(
            $this->catalogue->generateSlots($provider, $offering, (string) $data['from'], (string) $data['to'])
        ));
    }

    /**
     * Moves the provider's own status. This is the switch a deployment without a
     * platform console needs to make a clinic bookable, so it is behind a config
     * boundary (`gates.provider_self_activation`) that production leaves off.
     */
    public function updateStatus(Request $request, string $provider): JsonResponse
    {
        abort_unless((bool) config('gates.provider_self_activation'), 403, 'provider_self_activation_disabled');

        $data = $request->validate([
            'status' => ['required', 'in:pending,active,suspended,closed'],
        ]);

        DB::table('providers')->where('id', $provider)->update([
            'status' => (string) $data['status'],
            'updated_at' => now(),
        ]);

        return response()->json(['provider_id' => $provider, 'status' => (string) $data['status']]);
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
            ->get(['id', 'code', 'name', 'city', 'timezone', 'status']);

        return response()->json(['data' => $branches]);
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
