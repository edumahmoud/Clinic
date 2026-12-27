<?php

declare(strict_types=1);

namespace App\Scheduling;

use App\Booking\CapacityRelease;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Slots left on sale by a week nobody publishes any more.
 *
 * A slot is visible only while its week is the doctor's published one in that branch, so
 * an `open` row whose version was withdrawn is invisible to every patient and still a
 * row the centre counts. Publishing now closes them as it withdraws a week; this sweep
 * closes the ones written before that, and the ones a week withdrawn another way left
 * behind. A slot somebody is standing on - a confirmed visit or a live hold - is not
 * touched: it is not on sale to lose.
 */
final class WithdrawnWeekSlots
{
    /**
     * @return array{examined: int, closed: int}
     */
    public function close(int $limit = 500): array
    {
        $now = CarbonImmutable::now('UTC');
        $ids = $this->candidates($now)
            ->selectRaw('appointment_slots.id as slot_id')
            ->limit($limit)
            ->pluck('slot_id')
            ->all();

        if ($ids === []) {
            return ['examined' => 0, 'closed' => 0];
        }

        $closed = 0;

        foreach (array_chunk($ids, 200) as $chunk) {
            $closed += DB::table('appointment_slots')
                ->whereIn('id', $chunk)
                ->where('status', 'open')
                ->update(['status' => 'cancelled', 'updated_at' => $now]);
        }

        foreach ($ids as $id) {
            $slot = DB::table('appointment_slots')
                ->where('id', $id)
                ->first(['id', 'provider_id', 'branch_id', 'offering_id', 'doctor_profile_id', 'schedule_version', 'starts_at']);

            if ($slot === null) {
                continue;
            }

            DB::table('provider_audit_log')->insert([
                'id' => (string) Str::uuid(),
                'provider_id' => (string) $slot->provider_id,
                'actor_user_id' => null,
                'actor_role' => 'system',
                'action' => 'slots.withdrawn',
                'entity_type' => 'appointment_slot',
                'entity_id' => (string) $slot->id,
                'branch_id' => $slot->branch_id,
                'before_state' => json_encode(['status' => 'open']),
                'after_state' => json_encode([
                    'status' => 'cancelled',
                    'reason' => 'week_not_published',
                    'schedule_version' => (int) $slot->schedule_version,
                    'offering_id' => $slot->offering_id,
                ]),
                'occurred_at' => $now,
            ]);
        }

        return ['examined' => count($ids), 'closed' => $closed];
    }

    private function candidates(CarbonImmutable $now): Builder
    {
        return DB::table('appointment_slots')
            ->where('appointment_slots.status', 'open')
            ->where('appointment_slots.starts_at', '>', $now)
            ->whereNotNull('appointment_slots.provider_id')
            ->whereNotExists(function (Builder $published): void {
                $published->select(DB::raw('1'))
                    ->from('doctor_schedules as weeks')
                    ->whereColumn('weeks.provider_id', 'appointment_slots.provider_id')
                    ->whereColumn('weeks.schedule_version', 'appointment_slots.schedule_version')
                    ->where('weeks.status', 'published')
                    // The doctor and the branch, or - for a week written before those
                    // columns existed - the offering that week was published through.
                    ->where(function (Builder $doctor): void {
                        $doctor->whereColumn('weeks.doctor_profile_id', 'appointment_slots.doctor_profile_id')
                            ->orWhere(function (Builder $legacy): void {
                                $legacy->whereNull('weeks.doctor_profile_id')
                                    ->whereColumn('weeks.offering_id', 'appointment_slots.offering_id');
                            });
                    })
                    ->where(function (Builder $branch): void {
                        $branch->whereColumn('weeks.branch_id', 'appointment_slots.branch_id')
                            ->orWhere(function (Builder $legacy): void {
                                $legacy->whereNull('weeks.branch_id')
                                    ->whereColumn('weeks.offering_id', 'appointment_slots.offering_id');
                            });
                    });
            })
            ->whereNotExists(function (Builder $reservations) use ($now): void {
                $reservations->select(DB::raw('1'))
                    ->from('appointment_reservations as reservations')
                    ->whereColumn('reservations.slot_id', 'appointment_slots.id')
                    ->whereIn('reservations.state', CapacityRelease::BLOCKING_STATES)
                    ->where(function (Builder $deadline) use ($now): void {
                        $deadline->where('reservations.state', 'confirmed')
                            ->orWhere(function (Builder $waiting) use ($now): void {
                                $waiting->whereIn('reservations.state', CapacityRelease::HOLDING_STATES)
                                    ->where(function (Builder $expiry) use ($now): void {
                                        $expiry->whereNull('reservations.expires_at')
                                            ->orWhere('reservations.expires_at', '>', $now);
                                    });
                            });
                    });
            });
    }
}
