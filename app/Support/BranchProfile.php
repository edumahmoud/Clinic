<?php

declare(strict_types=1);

namespace App\Support;

use App\Scheduling\OpeningHours;

/**
 * One branch, as a patient reads it.
 *
 * The address is the line a person reads, the phone is the one the clinic answers, the
 * hours are per day, and the coordinates are the ones a map needs. A field the clinic
 * has not filled is null rather than absent, so a client draws the same card with less
 * on it.
 */
final class BranchProfile
{
    /**
     * @return array<string, mixed>
     */
    public static function public(object $row): array
    {
        /** @var array<string, mixed> $branch */
        $branch = (array) $row;

        $line = $branch['address_line'] ?? null;
        $city = $branch['city'] ?? null;

        $parts = array_values(array_filter(
            [is_string($line) ? trim($line) : '', is_string($city) ? trim($city) : ''],
            static fn (string $part): bool => $part !== '',
        ));

        $hours = $branch['opening_hours'] ?? null;

        return [
            'id' => isset($branch['id']) ? (string) $branch['id'] : null,
            'code' => isset($branch['code']) ? (string) $branch['code'] : null,
            'name' => isset($branch['name']) ? (string) $branch['name'] : null,
            // A screen that lists the centre's own branches needs to say which are open and
            // which is the main one; a patient reading a card ignores both.
            'status' => isset($branch['status']) ? (string) $branch['status'] : null,
            'is_primary' => (bool) ($branch['is_primary'] ?? false),
            'address' => $parts === [] ? null : implode('، ', $parts),
            'address_line' => $line,
            'city' => $city,
            'phone' => $branch['phone'] ?? null,
            // The week as the platform has always returned it: one string per day.
            'opening_hours' => OpeningHours::legacy($hours),
            // The same week, normalised: every day of the seven is named, with whether
            // it is closed and the windows it is open for. A midday break is simply two
            // windows, which a single string cannot say. Both are returned so a caller
            // reading the string keeps working while the console reads this one.
            'hours' => OpeningHours::normalised($hours),
            'latitude' => isset($branch['latitude']) ? (float) $branch['latitude'] : null,
            'longitude' => isset($branch['longitude']) ? (float) $branch['longitude'] : null,
            'timezone' => $branch['timezone'] ?? null,
        ];
    }
}
