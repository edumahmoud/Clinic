<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The provider's own patients, searchable by name or phone.
 *
 * A patient belongs to a provider only through an appointment they hold with it, so the
 * list is derived from the provider's own appointments and never from the whole patients
 * table. Nothing clinical is returned: the name, the contact the front desk needs, and
 * how many visits link them to this provider.
 */
final class ProviderPatientController extends Controller
{
    public function index(Request $request, string $provider): JsonResponse
    {
        $search = $request->query('q');
        $perPage = min(100, max(1, (int) $request->query('per_page', '25')));

        $page = DB::table('appointments as a')
            ->join('patients as pt', 'pt.id', '=', 'a.patient_id')
            ->leftJoin('users as pu', 'pu.id', '=', 'pt.user_id')
            ->where('a.provider_id', $provider)
            ->when(is_string($search) && trim($search) !== '', function (Builder $query) use ($search): void {
                $term = '%'.addcslashes(trim($search), '\\%_').'%';
                $query->where(function (Builder $inner) use ($term): void {
                    $inner->where('pt.display_name', 'like', $term)
                        ->orWhere('pt.phone', 'like', $term)
                        ->orWhere('pu.phone', 'like', $term);
                });
            })
            ->groupBy('pt.id', 'pt.display_name', 'pt.phone', 'pu.phone')
            ->orderBy('pt.display_name')
            ->select([
                'pt.id',
                'pt.display_name',
                DB::raw('COALESCE(pt.phone, pu.phone) as phone'),
                DB::raw('COUNT(a.id) as appointment_count'),
            ])
            ->paginate($perPage);

        return response()->json([
            'data' => array_map(static fn (object $row): array => [
                'patient_id' => (string) $row->id,
                'display_name' => (string) $row->display_name,
                'phone' => $row->phone === null ? null : (string) $row->phone,
                'appointment_count' => (int) $row->appointment_count,
            ], $page->items()),
            'meta' => [
                'total' => $page->total(),
                'per_page' => $page->perPage(),
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
            ],
        ]);
    }
}
