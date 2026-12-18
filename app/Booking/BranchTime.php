<?php

declare(strict_types=1);

namespace App\Booking;

use Illuminate\Support\Facades\DB;

/**
 * The branch timezone, which decides which service date an instant belongs to.
 *
 * Timestamps are stored in UTC; a service date is a branch-local calendar day, so
 * the guard row key is derived through this lookup rather than from UTC.
 */
final class BranchTime
{
    public static function timezone(string $providerId, string $branchId): string
    {
        $timezone = DB::table('branches')
            ->where('provider_id', $providerId)
            ->where('id', $branchId)
            ->value('timezone');

        return is_string($timezone) && $timezone !== '' ? $timezone : 'Africa/Cairo';
    }
}
