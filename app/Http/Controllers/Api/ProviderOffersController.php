<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Audit\AuditLog;
use App\Authorization\ProviderAccess;
use App\Http\Controllers\Concerns\RecordsAudit;
use App\Http\Controllers\Controller;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The centre's price offers, over HTTP.
 *
 * The rules are the Livewire screen's rules, written once here as well so the two
 * surfaces cannot disagree about what an offer is: a percentage or an amount, one scope
 * (all, a service, a doctor, a branch), a window, and an optional cap on uses. Supervisor
 * only, and every write goes to the audit trail.
 */
final class ProviderOffersController extends Controller
{
    use RecordsAudit;

    public function index(Request $request, string $provider): JsonResponse
    {
        $this->authorizeManager($request, $provider);

        $offers = DB::table('price_offers')
            ->where('provider_id', $provider)
            ->orderByDesc('created_at')
            ->limit(50)
            ->get()
            ->map(static function (object $row): array {
                /** @var array<string, mixed> $offer */
                $offer = (array) $row;

                return [
                    'id' => (string) $offer['id'],
                    'name' => (string) $offer['name'],
                    'kind' => (string) $offer['kind'],
                    'percent_off' => $offer['percent_off'] === null ? null : (int) $offer['percent_off'],
                    'amount_off_minor' => $offer['amount_off_minor'] === null ? null : (int) $offer['amount_off_minor'],
                    'scope' => (string) $offer['scope'],
                    'provider_service_id' => $offer['provider_service_id'],
                    'doctor_profile_id' => $offer['doctor_profile_id'],
                    'branch_id' => $offer['branch_id'],
                    'starts_at' => (string) $offer['starts_at'],
                    'ends_at' => (string) $offer['ends_at'],
                    'max_uses' => $offer['max_uses'] === null ? null : (int) $offer['max_uses'],
                    'used_count' => (int) $offer['used_count'],
                    'status' => (string) $offer['status'],
                ];
            })
            ->values()
            ->all();

        return response()->json([
            'data' => $offers,
            'services' => DB::table('provider_services')
                ->where('provider_id', $provider)
                ->orderBy('name_ar')
                ->get(['id', 'name_ar'])
                ->all(),
            'doctors' => DB::table('doctor_service_branches as o')
                ->join('doctor_profiles as d', 'd.id', '=', 'o.doctor_profile_id')
                ->leftJoin('users as u', 'u.id', '=', 'd.user_id')
                ->where('o.provider_id', $provider)
                ->distinct()
                ->get(['d.id', 'u.name'])
                ->all(),
            'branches' => DB::table('branches')
                ->where('provider_id', $provider)
                ->orderBy('code')
                ->get(['id', 'name'])
                ->all(),
        ]);
    }

    public function store(Request $request, string $provider): JsonResponse
    {
        $this->authorizeManager($request, $provider);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'kind' => ['required', 'in:percent,amount'],
            'percent' => ['required_if:kind,percent', 'nullable', 'integer', 'min:1', 'max:99'],
            'amount' => ['required_if:kind,amount', 'nullable', 'numeric', 'min:1'],
            'scope' => ['required', 'in:all,service,doctor,branch'],
            'provider_service_id' => ['nullable', 'string'],
            'doctor_profile_id' => ['nullable', 'string'],
            'branch_id' => ['nullable', 'string'],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date', 'after:starts_at'],
            'max_uses' => ['nullable', 'integer', 'min:1'],
        ]);

        $id = (string) Str::uuid();
        $scope = (string) $data['scope'];

        $row = [
            'id' => $id,
            'provider_id' => $provider,
            'name' => (string) $data['name'],
            'kind' => (string) $data['kind'],
            'percent_off' => $data['kind'] === 'percent' ? (int) $data['percent'] : null,
            'amount_off_minor' => $data['kind'] === 'amount' ? (int) round(((float) $data['amount']) * 100) : null,
            'scope' => $scope,
            'provider_service_id' => $scope === 'service' ? ($data['provider_service_id'] ?? null) : null,
            'doctor_profile_id' => $scope === 'doctor' ? ($data['doctor_profile_id'] ?? null) : null,
            'branch_id' => $scope === 'branch' ? ($data['branch_id'] ?? null) : null,
            'starts_at' => CarbonImmutable::parse((string) $data['starts_at'], 'Africa/Cairo')->startOfDay()->utc()->toDateTimeString(),
            'ends_at' => CarbonImmutable::parse((string) $data['ends_at'], 'Africa/Cairo')->endOfDay()->utc()->toDateTimeString(),
            'max_uses' => $data['max_uses'] ?? null,
            'used_count' => 0,
            'status' => 'active',
            'created_by_user_id' => $this->userId($request),
            'created_at' => now(),
            'updated_at' => now(),
        ];

        DB::table('price_offers')->insert($row);

        $this->audit($request, $provider, 'pricing.offer_created', 'price_offer', $id, [], [
            'name' => $row['name'],
            'kind' => $row['kind'],
            'scope' => $scope,
        ]);

        return response()->json(['offer_id' => $id, 'status' => 'active'], 201);
    }

    public function update(Request $request, string $provider, string $offer): JsonResponse
    {
        $this->authorizeManager($request, $provider);

        $data = $request->validate([
            'status' => ['required', 'in:active,paused'],
        ]);

        $exists = DB::table('price_offers')->where('provider_id', $provider)->where('id', $offer)->exists();

        if (! $exists) {
            throw new NotFoundHttpException('Offer not found.');
        }

        DB::table('price_offers')
            ->where('provider_id', $provider)
            ->where('id', $offer)
            ->update(['status' => (string) $data['status'], 'updated_at' => now()]);

        $this->audit($request, $provider, 'pricing.offer_status_changed', 'price_offer', $offer, [], [
            'status' => (string) $data['status'],
        ]);

        return response()->json(['offer_id' => $offer, 'status' => (string) $data['status']]);
    }

    private function authorizeManager(Request $request, string $provider): void
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        abort_unless(
            (new ProviderAccess((string) $user->id))->hasRole($provider, 'provider_supervisor'),
            403,
            'supervisor_required',
        );
    }

    private function userId(Request $request): ?string
    {
        $user = $request->user();

        return $user instanceof User ? (string) $user->id : null;
    }
}
