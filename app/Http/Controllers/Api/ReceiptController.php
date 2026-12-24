<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Authorization\ProviderAccess;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Receipts\ReceiptDocument;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * The same receipt the counter prints, for the app that draws its own.
 *
 * Money is the gate: a member reads a visit's receipt only with the grant that may
 * handle money on the branch the visit belongs to. The numbers come from the one
 * assembly both readers share.
 */
final class ReceiptController extends Controller
{
    public function __construct(private readonly ReceiptDocument $documents) {}

    public function show(Request $request, string $provider, string $appointment): JsonResponse
    {
        $user = Auth::guard('sanctum')->user() ?? $request->user();

        abort_unless($user instanceof User, 401);

        $access = new ProviderAccess((string) $user->id);
        $branchId = DB::table('appointments')
            ->where('provider_id', $provider)
            ->where('id', $appointment)
            ->value('branch_id');

        // Whoever takes the money hands over the receipt, so the `collection` grant opens
        // this too; `finance` stays accepted beside it for the owner and the accountant.
        abort_unless(
            is_string($branchId)
            && (
                $access->mayActOnBranch($provider, 'collection', $branchId)
                || $access->mayActOnBranch($provider, 'finance', $branchId)
            ),
            403,
            'finance_forbidden',
        );

        return response()->json([
            'receipt' => $this->documents->forVisit($provider, $appointment) + [
                'printed_by' => (string) $user->name,
                'printed_at' => now()->toIso8601String(),
            ],
        ]);
    }
}
