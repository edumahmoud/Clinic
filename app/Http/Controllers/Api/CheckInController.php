<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Authorization\ProviderAccess;
use App\Booking\CheckInCodes;
use App\Booking\CheckInRefused;
use App\Http\Controllers\Concerns\RecordsAudit;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\PublicUrl;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The QR pass, and the two ends of it.
 *
 * A staff member with the operations capability issues a pass for one appointment; the
 * patient presents it and the appointment checks itself in through the same transition
 * the front desk uses. The redeem endpoint carries no session: the pass is the credential,
 * it is bound to one appointment, it works once and it expires in minutes.
 */
final class CheckInController extends Controller
{
    use RecordsAudit;

    public function __construct(private readonly CheckInCodes $codes) {}

    public function issue(Request $request, string $provider, string $appointment): JsonResponse
    {
        $user = $request->user();

        abort_unless($user instanceof User, 401);

        $branchId = DB::table('appointments')
            ->where('provider_id', $provider)
            ->where('id', $appointment)
            ->value('branch_id');

        if ($branchId === null) {
            return response()->json(['reason' => 'appointment_not_found'], 404);
        }

        // A pass for a visit in another branch is not this member's to issue.
        abort_unless(
            (new ProviderAccess((string) $user->id))->mayActOnBranch($provider, 'operations', (string) $branchId),
            403,
            'branch_scope_forbidden',
        );

        try {
            $pass = $this->codes->issue($provider, $appointment, (string) $user->id);
        } catch (CheckInRefused $refused) {
            return response()->json(['reason' => $refused->reason], $refused->status);
        }

        // Issuing the credential that turns a booking into an arrival is an administrative
        // act, so it belongs in the trail next to the check-in it makes possible.
        $this->audit($request, $provider, 'check_in_code.issued', 'appointment', $appointment, [], [
            'expires_at' => $pass['expires_at'],
        ], (string) $branchId);

        return response()->json([
            'appointment_id' => $appointment,
            'code' => $pass['code'],
            'expires_at' => $pass['expires_at'],
            // What the QR encodes: one URL, so any scanner opens the same thing.
            'check_in_url' => PublicUrl::to('/api/v1/check-in/'.$pass['code']),
        ], 201);
    }

    public function redeem(string $code): JsonResponse
    {
        try {
            return response()->json($this->codes->redeem($code));
        } catch (CheckInRefused $refused) {
            return response()->json(['reason' => $refused->reason], $refused->status);
        }
    }
}
