<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Authorization\ProviderAccess;
use App\Http\Controllers\Concerns\RecordsAudit;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Reads a provider the caller is a member of. Reaching this method at all means
 * the `provider.access` middleware already authorised the tenant.
 */
final class ProviderController extends Controller
{
    use RecordsAudit;

    /**
     * The centre's own name, as it appears on every screen.
     *
     * Supervisor only, and additive: the read above is what every other screen uses.
     */
    public function update(Request $request, string $provider): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        abort_unless(
            (new ProviderAccess((string) $user->id))->hasRole($provider, 'provider_supervisor'),
            403,
            'supervisor_required',
        );

        $data = $request->validate([
            'display_name' => ['required', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:20'],
            'address' => ['nullable', 'string', 'max:255'],
        ]);

        $change = [
            'display_name' => trim((string) $data['display_name']),
            'phone' => isset($data['phone']) && trim((string) $data['phone']) !== '' ? trim((string) $data['phone']) : null,
            'address' => isset($data['address']) && trim((string) $data['address']) !== '' ? trim((string) $data['address']) : null,
            'updated_at' => now(),
        ];

        DB::table('providers')->where('id', $provider)->update($change);

        $this->audit($request, $provider, 'provider.updated', 'provider', $provider, [], $change);

        return response()->json([
            'provider_id' => $provider,
            'display_name' => $change['display_name'],
            'phone' => $change['phone'],
            'address' => $change['address'],
        ]);
    }

    public function show(Request $request, string $provider): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $record = DB::table('providers')->where('id', $provider)->first();

        abort_if($record === null, 404);

        /** @var array<string, mixed> $row */
        $row = (array) $record;
        $branches = DB::table('branches')->where('provider_id', $provider)->count();

        return response()->json([
            'provider' => [
                'id' => $row['id'] ?? null,
                'display_name' => $row['display_name'] ?? null,
                'legal_name' => $row['legal_name'] ?? null,
                'phone' => $row['phone'] ?? null,
                'address' => $row['address'] ?? null,
                'status' => $row['status'] ?? null,
                'branches' => $branches,
            ],
            'viewer' => ['id' => $user->id],
        ]);
    }
}
