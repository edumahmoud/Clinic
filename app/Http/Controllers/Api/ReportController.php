<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ReportRangeRequest;
use App\Reports\ProviderReports;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * The provider's own numbers.
 *
 * The `provider.access` middleware proves the caller is an active member and
 * `provider.reports` proves they may see the numbers; what is left is to make sure
 * a branch or doctor filter belongs to this provider, so a filter cannot be used to
 * read another tenant's data.
 */
final class ReportController extends Controller
{
    public function __construct(private readonly ProviderReports $reports) {}

    public function appointments(ReportRangeRequest $request, string $provider): JsonResponse
    {
        $filters = $this->filters($request, $provider);

        return response()->json($this->reports->appointments($provider, $filters));
    }

    public function revenue(ReportRangeRequest $request, string $provider): JsonResponse
    {
        $filters = $this->filters($request, $provider);

        return response()->json($this->reports->revenue($provider, $filters));
    }

    public function rates(ReportRangeRequest $request, string $provider): JsonResponse
    {
        $filters = $this->filters($request, $provider);

        return response()->json($this->reports->rates($provider, $filters));
    }

    /**
     * @return array{from: string, to: string, branch_id?: string|null, doctor_profile_id?: string|null, group_by?: string|null}
     */
    private function filters(ReportRangeRequest $request, string $provider): array
    {
        $filters = $request->filters();

        if (isset($filters['branch_id'])) {
            $belongs = DB::table('branches')
                ->where('provider_id', $provider)
                ->where('id', $filters['branch_id'])
                ->exists();

            abort_if($belongs === false, 404, 'branch_not_found');
        }

        return $filters;
    }
}
