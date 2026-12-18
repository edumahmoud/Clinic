<?php

declare(strict_types=1);

namespace App\Scheduling;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Reads bookable availability for one offering in one time window.
 *
 * One query, no per-slot lookups: the slots are filtered by status and by the
 * absence of a live reservation in a single statement, so a hundred slots cost the
 * same as one. Times are returned in UTC; the caller formats them in the branch
 * timezone for display.
 */
final class Availability
{
    /**
     * @return Collection<int, array{id: string, starts_at: string, ends_at: string}>
     */
    public function forOffering(
        string $providerId,
        string $offeringId,
        CarbonImmutable $fromUtc,
        CarbonImmutable $toUtc
    ): Collection {
        return DB::table('appointment_slots as slots')
            ->where('slots.provider_id', $providerId)
            ->where('slots.offering_id', $offeringId)
            ->where('slots.status', 'open')
            ->whereBetween('slots.starts_at', [$fromUtc->utc()->toDateTimeString(), $toUtc->utc()->toDateTimeString()])
            ->whereNotExists(function ($query): void {
                $query->select(DB::raw('1'))
                    ->from('appointment_reservations as reservations')
                    ->whereColumn('reservations.slot_id', 'slots.id')
                    ->whereIn('reservations.state', ['active_hold', 'active_approval_request', 'confirmed']);
            })
            ->orderBy('slots.starts_at')
            ->get()
            ->map(fn (object $row): array => [
                'id' => (string) ((array) $row)['id'],
                'starts_at' => (string) ((array) $row)['starts_at'],
                'ends_at' => (string) ((array) $row)['ends_at'],
            ]);
    }
}
