<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Audit\AuditLog;
use App\Http\Controllers\Controller;
use App\Http\Requests\RegisterProviderRequest;
use App\Models\User;
use App\Services\ProviderOnboarding;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * Self-service onboarding: a signed-in user registers a provider and becomes its
 * first supervisor in the same transaction, so the provider is reachable the
 * moment it exists. The provider starts `pending` and stays out of the public
 * marketplace until it is verified.
 */
final class ProviderOnboardingController extends Controller
{
    public function __construct(private readonly ProviderOnboarding $onboarding) {}

    public function store(RegisterProviderRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        /** @var array{provider_type: string, legal_name: string, display_name: string, name_ar?: string|null, name_en?: string|null, slogan?: string|null, brand_color?: string|null, country_code?: string, default_currency?: string} $attributes */
        $attributes = $request->validated();

        $providerId = $this->onboarding->register($user->id, $attributes);

        app(AuditLog::class)->record(
            $providerId,
            $user->id,
            'provider_supervisor',
            'provider.created',
            'provider',
            $providerId,
            [],
            $attributes,
            null,
            $request->ip(),
        );

        return response()->json([
            'provider' => [
                'id' => $providerId,
                'status' => (string) DB::table('providers')->where('id', $providerId)->value('status'),
            ],
            'membership' => [
                'role' => 'provider_supervisor',
            ],
        ], 201);
    }
}
