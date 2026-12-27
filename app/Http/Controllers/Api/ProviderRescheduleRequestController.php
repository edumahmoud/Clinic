<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Booking\RescheduleRequests;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The centre's queue of patients waiting to hear whether their new time is agreed.
 *
 * The app only asks; these are the routes where a person answers, and answering is what
 * moves the visit or leaves it where it is.
 */
final class ProviderRescheduleRequestController extends Controller
{
    public function __construct(private readonly RescheduleRequests $requests) {}

    public function index(Request $request, string $provider): JsonResponse
    {
        $branch = $request->query('branch_id');

        return response()->json([
            'data' => $this->requests->queue($provider, is_string($branch) && $branch !== '' ? $branch : null),
        ]);
    }

    public function approve(Request $request, string $provider, string $reschedule): JsonResponse
    {
        $key = (string) $request->header('Idempotency-Key');

        return response()->json(
            $this->requests->approve($provider, $reschedule, $this->user($request), $key === '' ? null : mb_substr($key, 0, 64)),
        );
    }

    public function reject(Request $request, string $provider, string $reschedule): JsonResponse
    {
        $note = $request->input('note');

        return response()->json(
            $this->requests->reject($provider, $reschedule, $this->user($request), is_string($note) ? $note : null),
        );
    }

    private function user(Request $request): string
    {
        return (string) $request->user()?->getAuthIdentifier();
    }
}
