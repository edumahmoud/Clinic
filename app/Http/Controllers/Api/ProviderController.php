<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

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
                'status' => $row['status'] ?? null,
                'branches' => $branches,
            ],
            'viewer' => ['id' => $user->id],
        ]);
    }
}
