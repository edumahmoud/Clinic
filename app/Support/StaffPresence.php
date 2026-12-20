<?php

declare(strict_types=1);

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Who of the booking team is on the system right now.
 *
 * There is no shift roster, so presence is what the system already knows: Laravel keeps
 * a row in `sessions` for every signed-in person and moves its `last_activity` on each
 * request. A booking employee counts as available while that stamp is inside the window,
 * which is the only signal the code holds. Nothing here decides who may look.
 */
final class StaffPresence
{
    /** The roles that answer the phone and the desk. */
    private const BOOKING_ROLES = ['booking_employee'];

    /**
     * @return list<array{id: string, name: string, role: string, last_seen: string}>
     */
    public static function available(
        string $providerId,
        string $timezone = 'Africa/Cairo',
        int $minutes = 15,
    ): array {
        $since = CarbonImmutable::now()->subMinutes($minutes)->getTimestamp();

        $rows = DB::table('provider_memberships as m')
            ->join('users as u', 'u.id', '=', 'm.user_id')
            ->join('provider_role_assignments as r', function ($join) use ($providerId): void {
                $join->on('r.membership_id', '=', 'm.id')
                    ->where('r.provider_id', '=', $providerId)
                    ->whereIn('r.role', self::BOOKING_ROLES)
                    ->where('r.status', '=', 'active');
            })
            ->join('sessions as s', 's.user_id', '=', 'm.user_id')
            ->where('m.provider_id', '=', $providerId)
            ->where('m.status', '=', 'active')
            ->where('s.last_activity', '>=', $since)
            ->groupBy('m.user_id', 'u.name', 'r.role')
            ->orderByRaw('max(s.last_activity) desc')
            ->get([
                'm.user_id as user_id',
                'u.name as name',
                'r.role as role',
                DB::raw('max(s.last_activity) as last_activity'),
            ]);

        $present = [];

        foreach ($rows as $row) {
            /** @var array<string, mixed> $data */
            $data = (array) $row;

            $present[] = [
                'id' => (string) $data['user_id'],
                'name' => (string) $data['name'],
                'role' => (string) $data['role'],
                'last_seen' => Display::time(
                    CarbonImmutable::createFromTimestamp((int) $data['last_activity'])->toDateTimeString(),
                    $timezone,
                ),
            ];
        }

        return $present;
    }
}
