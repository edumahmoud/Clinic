<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Audit\AuditLog;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Platform operations: who is waiting to be verified, and the decision to open or
 * close a provider.
 *
 * Every method here runs behind `platform.admin`, which is an account-level grant,
 * so a clinic's own supervisor cannot reach it however senior they are inside their
 * clinic.
 */
final class PlatformAdminController extends Controller
{
    public function providers(Request $request): JsonResponse
    {
        $status = $request->query('status');
        $perPage = min(50, max(1, (int) $request->query('per_page', '20')));

        $page = DB::table('providers')
            ->when(
                is_string($status) && $status !== '',
                static fn ($query) => $query->where('status', $status)
            )
            ->orderBy('created_at')
            ->paginate($perPage);

        return response()->json([
            'data' => array_map(static function (object $row): array {
                /** @var array<string, mixed> $provider */
                $provider = (array) $row;

                return [
                    'id' => (string) $provider['id'],
                    'legal_name' => (string) $provider['legal_name'],
                    'display_name' => (string) $provider['display_name'],
                    'provider_type' => (string) $provider['provider_type'],
                    'country_code' => (string) $provider['country_code'],
                    'status' => (string) $provider['status'],
                    'created_at' => $provider['created_at'],
                    'verified_at' => $provider['verified_at'],
                    'members' => DB::table('provider_memberships')
                        ->where('provider_id', (string) $provider['id'])
                        ->where('status', 'active')
                        ->count(),
                    'branches' => DB::table('branches')
                        ->where('provider_id', (string) $provider['id'])
                        ->count(),
                ];
            }, $page->items()),
            'meta' => [
                'total' => $page->total(),
                'per_page' => $page->perPage(),
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
            ],
        ]);
    }

    /**
     * The only way a provider becomes visible in the marketplace, or stops being.
     */
    public function updateProviderStatus(Request $request, string $provider): JsonResponse
    {
        $data = $request->validate([
            'status' => ['required', 'in:pending,active,suspended,closed'],
        ]);

        $exists = DB::table('providers')->where('id', $provider)->exists();

        if ($exists === false) {
            return response()->json(['reason' => 'provider_not_found'], 404);
        }

        $status = (string) $data['status'];
        $previous = DB::table('providers')->where('id', $provider)->value('status');
        $now = now();

        DB::table('providers')->where('id', $provider)->update([
            'status' => $status,
            'verified_at' => $status === 'active' ? $now : null,
            'updated_at' => $now,
        ]);

        // Opening or closing a clinic is the largest change this API can make, so it is
        // audited against the provider even though the actor is not a member of it.
        $user = $request->user();

        app(AuditLog::class)->record(
            $provider,
            $user instanceof User ? (string) $user->id : null,
            'platform',
            'provider.status_changed',
            'provider',
            $provider,
            ['status' => $previous === null ? null : (string) $previous],
            ['status' => $status],
            null,
            $request->ip(),
        );

        return response()->json(['provider_id' => $provider, 'status' => $status]);
    }
}
