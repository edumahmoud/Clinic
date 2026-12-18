<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Scheduling\ScheduleLeaves;
use App\Scheduling\ScheduleRefused;
use App\Scheduling\SlotOverrides;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The two scheduling edits a clinic makes by hand: a doctor's leave, and one slot that
 * is closed, reopened or moved. Both answer with the reason a refusal carries, so the
 * caller can tell an overlap from a slot that already has a patient in it.
 */
final class ScheduleEditController extends Controller
{
    public function __construct(
        private readonly ScheduleLeaves $leaves,
        private readonly SlotOverrides $slots,
    ) {}

    public function indexLeaves(string $provider, string $offering): JsonResponse
    {
        return $this->attempt(fn (): JsonResponse => response()->json([
            'data' => $this->leaves->list($provider, $offering),
        ]));
    }

    public function storeLeave(Request $request, string $provider, string $offering): JsonResponse
    {
        $data = $request->validate([
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date', 'after:starts_at'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        return $this->attempt(fn (): JsonResponse => response()->json([
            'leave' => $this->leaves->create(
                $provider,
                $offering,
                $this->user($request),
                CarbonImmutable::parse((string) $data['starts_at']),
                CarbonImmutable::parse((string) $data['ends_at']),
                isset($data['reason']) ? (string) $data['reason'] : null,
            ),
        ], 201));
    }

    public function destroyLeave(string $provider, string $leave): JsonResponse
    {
        return $this->attempt(function () use ($provider, $leave): JsonResponse {
            $this->leaves->delete($provider, $leave);

            return response()->json(['deleted' => true]);
        });
    }

    public function updateSlot(Request $request, string $provider, string $slot): JsonResponse
    {
        $data = $request->validate([
            'status' => ['nullable', 'string', 'in:open,blocked'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date'],
        ]);

        return $this->attempt(fn (): JsonResponse => response()->json([
            'slot' => $this->slots->update(
                $provider,
                $slot,
                isset($data['status']) ? (string) $data['status'] : null,
                isset($data['starts_at']) ? CarbonImmutable::parse((string) $data['starts_at']) : null,
                isset($data['ends_at']) ? CarbonImmutable::parse((string) $data['ends_at']) : null,
            ),
        ]));
    }

    private function user(Request $request): string
    {
        $user = $request->user();

        abort_unless($user instanceof User, 401);

        return (string) $user->id;
    }

    private function attempt(callable $work): JsonResponse
    {
        try {
            return $work();
        } catch (ScheduleRefused $refused) {
            return response()->json(['reason' => $refused->reason], $refused->status);
        }
    }
}
