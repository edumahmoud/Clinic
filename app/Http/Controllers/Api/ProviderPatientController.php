<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Authorization\ProviderAccess;
use App\Http\Controllers\Controller;
use App\Models\User;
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
 *
 * The branch rule is the appointment list's rule, because the list is the same rows: a
 * member whose grant covers one branch reads that branch, and naming no branch is not a
 * request for all of them.
 */
final class ProviderPatientController extends Controller
{
    public function index(Request $request, string $provider): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $search = $request->query('q');
        $perPage = min(100, max(1, (int) $request->query('per_page', '25')));
        $branch = $request->query('branch_id');

        $access = new ProviderAccess((string) $user->id);
        // The payload carries the branch, so the question is about that branch: a
        // provider-wide member may ask for any of them, and a branch-scoped one only for
        // the branch the grant names. Naming no branch stays the provider-wide read.
        if (is_string($branch) && $branch !== '') {
            if (! $access->mayActOnBranch($provider, 'operations', $branch)) {
                return response()->json(['reason' => 'branch_scope_forbidden'], 403);
            }
        } elseif (! $access->hasRole($provider, 'provider_supervisor')
            && ! $access->hasCapability($provider, 'operations')) {
            return response()->json(['reason' => 'branch_scope_required'], 403);
        }

        $page = DB::table('appointments as a')
            ->join('patients as pt', 'pt.id', '=', 'a.patient_id')
            ->leftJoin('users as pu', 'pu.id', '=', 'pt.user_id')
            ->where('a.provider_id', $provider)
            ->when(is_string($branch) && $branch !== '', static fn (Builder $query): Builder => $query->where('a.branch_id', $branch))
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
