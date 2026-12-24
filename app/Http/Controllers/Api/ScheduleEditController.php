<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\AnswersRefusals;
use App\Http\Controllers\Concerns\RecordsAudit;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Scheduling\ScheduleLeaves;
use App\Scheduling\ScheduleRefused;
use App\Scheduling\SlotOverrides;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The two scheduling edits a clinic makes by hand: a doctor's leave, and one slot that
 * is closed, reopened or moved. Both answer with the reason a refusal carries, so the
 * caller can tell an overlap from a slot that already has a patient in it.
 */
final class ScheduleEditController extends Controller
{
    use AnswersRefusals;
    use RecordsAudit;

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

        return $this->attempt(function () use ($request, $provider, $offering, $data): JsonResponse {
            $leave = $this->leaves->create(
                $provider,
                $offering,
                $this->user($request),
                CarbonImmutable::parse((string) $data['starts_at']),
                CarbonImmutable::parse((string) $data['ends_at']),
                isset($data['reason']) ? (string) $data['reason'] : null,
            );

            $this->audit($request, $provider, 'leave.created', 'schedule_exception', $this->idOf($leave), [], $leave);

            return response()->json(['leave' => $leave], 201);
        });
    }

    public function destroyLeave(Request $request, string $provider, string $leave): JsonResponse
    {
        return $this->attempt(function () use ($request, $provider, $leave): JsonResponse {
            $before = $this->snapshot('schedule_exceptions', $provider, $leave, self::LEAVE_COLUMNS);

            $this->leaves->delete($provider, $leave);

            $this->audit($request, $provider, 'leave.deleted', 'schedule_exception', $leave, $before, []);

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

        return $this->attempt(function () use ($request, $provider, $slot, $data): JsonResponse {
            $before = $this->snapshot('appointment_slots', $provider, $slot, self::SLOT_COLUMNS);

            $updated = $this->slots->update(
                $provider,
                $slot,
                isset($data['status']) ? (string) $data['status'] : null,
                isset($data['starts_at']) ? CarbonImmutable::parse((string) $data['starts_at']) : null,
                isset($data['ends_at']) ? CarbonImmutable::parse((string) $data['ends_at']) : null,
            );

            $after = $this->snapshot('appointment_slots', $provider, $slot, self::SLOT_COLUMNS);

            $this->audit(
                $request,
                $provider,
                'slot.updated',
                'appointment_slot',
                $slot,
                $before,
                $after,
                $this->idOf($updated, 'branch_id'),
            );

            return response()->json(['slot' => $updated]);
        });
    }

    /** The leave fields an audit entry keeps. */
    private const LEAVE_COLUMNS = ['starts_at', 'ends_at', 'reason', 'exception_type'];

    /** The slot fields an audit entry keeps. */
    private const SLOT_COLUMNS = ['starts_at', 'ends_at', 'status'];

    /**
     * One row's audited columns, read live. Empty when the row is already gone.
     *
     * @param  array<int, string>  $columns
     * @return array<string, mixed>
     */
    private function snapshot(string $table, string $providerId, string $id, array $columns): array
    {
        $row = DB::table($table)->where('provider_id', $providerId)->where('id', $id)->first($columns);

        return $row === null ? [] : (array) $row;
    }

    /**
     * A string field from a service result, for use as an entity id.
     *
     * @param  array<string, mixed>  $row
     */
    private function idOf(array $row, string $key = 'id'): ?string
    {
        $value = $row[$key] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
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
            return $this->refusal($refused);
        }
    }
}
