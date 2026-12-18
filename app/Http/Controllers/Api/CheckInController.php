<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Booking\CheckInCodes;
use App\Booking\CheckInRefused;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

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
    public function __construct(private readonly CheckInCodes $codes) {}

    public function issue(Request $request, string $provider, string $appointment): JsonResponse
    {
        $user = $request->user();

        abort_unless($user instanceof User, 401);

        try {
            $pass = $this->codes->issue($provider, $appointment, (string) $user->id);
        } catch (CheckInRefused $refused) {
            return response()->json(['reason' => $refused->reason], $refused->status);
        }

        return response()->json([
            'appointment_id' => $appointment,
            'code' => $pass['code'],
            'expires_at' => $pass['expires_at'],
            // What the QR encodes: one URL, so any scanner opens the same thing.
            'check_in_url' => url('/api/v1/check-in/'.$pass['code']),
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
