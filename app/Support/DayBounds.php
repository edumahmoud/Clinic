<?php

declare(strict_types=1);

namespace App\Support;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\DB;

/**
 * A day as the centre lives it, in the UTC the rows are stored in.
 *
 * A branch keeps its own clock, and a day it names is that clock's day: a branch two
 * hours ahead is already on tomorrow's date while UTC is still on today's, so reading
 * `from`/`to` as UTC days loses every visit booked in those hours. Every answer here is
 * widened over the centre's own timezones - the earliest midnight and the latest end -
 * so a centre that works across zones still reads one list.
 */
final class DayBounds
{
    public const FALLBACK = 'Africa/Cairo';

    /**
     * The centre's timezones: one per branch, the fallback where a branch names none.
     *
     * @return array<int, string>
     */
    public static function zones(string $providerId): array
    {
        $zones = DB::table('branches')
            ->where('provider_id', $providerId)
            ->distinct()
            ->pluck('timezone')
            ->map(static fn ($zone): string => trim((string) $zone) === '' ? self::FALLBACK : (string) $zone)
            ->unique()
            ->values()
            ->all();

        return $zones === [] ? [self::FALLBACK] : $zones;
    }

    /** The first instant of the centre's current day, in UTC. */
    public static function startOfToday(string $providerId): string
    {
        $earliest = null;

        foreach (self::zones($providerId) as $zone) {
            $start = (new DateTimeImmutable('today', new DateTimeZone($zone)))
                ->setTimezone(new DateTimeZone('UTC'));

            if ($earliest === null || $start < $earliest) {
                $earliest = $start;
            }
        }

        return $earliest->format('Y-m-d H:i:s');
    }

    /**
     * The UTC bounds of a range of days the centre named.
     *
     * @return array{0: string, 1: string}|null null when neither end was named
     */
    public static function range(string $providerId, ?string $from, ?string $to): ?array
    {
        $from = is_string($from) && $from !== '' ? $from : null;
        $to = is_string($to) && $to !== '' ? $to : null;

        if ($from === null && $to === null) {
            return null;
        }

        $start = null;
        $end = null;

        foreach (self::zones($providerId) as $zone) {
            $zone = new DateTimeZone($zone);

            if ($from !== null) {
                $candidate = (new DateTimeImmutable($from.' 00:00:00', $zone))->setTimezone(new DateTimeZone('UTC'));

                if ($start === null || $candidate < $start) {
                    $start = $candidate;
                }
            }

            if ($to !== null) {
                $candidate = (new DateTimeImmutable($to.' 23:59:59', $zone))->setTimezone(new DateTimeZone('UTC'));

                if ($end === null || $candidate > $end) {
                    $end = $candidate;
                }
            }
        }

        return [
            $start === null ? '0000-00-00 00:00:00' : $start->format('Y-m-d H:i:s'),
            $end === null ? '9999-12-31 23:59:59' : $end->format('Y-m-d H:i:s'),
        ];
    }
}
