<?php

declare(strict_types=1);

namespace App\Scheduling;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Which schedule rows are one doctor's week in one branch.
 *
 * The week is the doctor's in a branch, so a week in another branch is that branch's and
 * stays out of this: a doctor who works in two places keeps two weeks. A week written
 * before the doctor and branch columns existed names both only through its offering, and
 * it is still his week here, so it counts when it was published through the offering the
 * caller came through or through any offering he has in this branch.
 */
final class DoctorWeekScope
{
    public static function inBranch(
        string $providerId,
        string $doctorProfileId,
        ?string $offeringId,
        string $branchId,
    ): Builder {
        $offeringsInBranch = DB::table('doctor_service_branches')
            ->where('provider_id', $providerId)
            ->where('doctor_profile_id', $doctorProfileId)
            ->where('branch_id', $branchId)
            ->select('id');

        $reachedThroughItsOffering = static function (Builder $reach) use ($offeringId, $offeringsInBranch): void {
            $reach->whereIn('offering_id', $offeringsInBranch);

            if ($offeringId !== null) {
                $reach->orWhere('offering_id', $offeringId);
            }
        };

        return DB::table('doctor_schedules')
            ->where('provider_id', $providerId)
            ->where(function (Builder $doctor) use ($doctorProfileId, $reachedThroughItsOffering): void {
                $doctor->where('doctor_profile_id', $doctorProfileId)
                    ->orWhere(function (Builder $legacy) use ($reachedThroughItsOffering): void {
                        $legacy->whereNull('doctor_profile_id')
                            ->where(function (Builder $reach) use ($reachedThroughItsOffering): void {
                                $reachedThroughItsOffering($reach);
                            });
                    });
            })
            ->where(function (Builder $branch) use ($branchId, $reachedThroughItsOffering): void {
                if ($branchId === '') {
                    $branch->whereNull('branch_id');

                    return;
                }

                $branch->where('branch_id', $branchId)
                    ->orWhere(function (Builder $legacy) use ($reachedThroughItsOffering): void {
                        $legacy->whereNull('branch_id')
                            ->where(function (Builder $reach) use ($reachedThroughItsOffering): void {
                                $reachedThroughItsOffering($reach);
                            });
                    });
            });
    }

    /**
     * The week the clinic last published for this doctor in this branch.
     *
     * @return array<string, mixed>|null
     */
    public static function published(
        string $providerId,
        string $doctorProfileId,
        ?string $offeringId,
        string $branchId,
    ): ?array {
        $week = self::inBranch($providerId, $doctorProfileId, $offeringId, $branchId)
            ->where('status', 'published')
            ->orderByDesc('schedule_version')
            ->first(['id', 'provider_id', 'offering_id', 'branch_id', 'doctor_profile_id', 'schedule_version', 'timezone', 'status']);

        if ($week === null) {
            return null;
        }

        /** @var array<string, mixed> $row */
        $row = (array) $week;

        return $row;
    }
}
