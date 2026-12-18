<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ReportRangeRequest;
use App\Reports\ProviderReports;
use App\Reports\ReportExporter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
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
    public function __construct(
        private readonly ProviderReports $reports,
        private readonly ReportExporter $exporter,
    ) {}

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
     * The same report as a file: `format=csv` or `format=pdf`.
     *
     * The numbers come from the same service the JSON uses, so an export can never
     * disagree with the screen it was taken from.
     */
    public function export(ReportRangeRequest $request, string $provider, string $report): Response
    {
        $format = strtolower((string) $request->query('format', 'csv'));

        if (! in_array($format, ['csv', 'pdf'], true)) {
            abort(422, 'unsupported_format');
        }

        $filters = $this->filters($request, $provider);

        $data = match ($report) {
            'appointments' => $this->reports->appointments($provider, $filters),
            'revenue' => $this->reports->revenue($provider, $filters),
            default => $this->reports->rates($provider, $filters),
        };

        $name = $report.'-'.$filters['from'].'-'.$filters['to'];

        if ($format === 'csv') {
            return response($this->exporter->csv($report, $data), 200, [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="'.$name.'.csv"',
            ]);
        }

        return response($this->exporter->pdf($report, $data), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$name.'.pdf"',
        ]);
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
