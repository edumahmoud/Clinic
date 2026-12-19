<?php

declare(strict_types=1);

namespace App\Support;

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
            'name' => isset($branch['name']) ? (string) $branch['name'] : null,
            'address' => $parts === [] ? null : implode('، ', $parts),
            'address_line' => $line,
            'city' => $city,
            'phone' => $branch['phone'] ?? null,
            'opening_hours' => self::hours($hours),
            'latitude' => isset($branch['latitude']) ? (float) $branch['latitude'] : null,
            'longitude' => isset($branch['longitude']) ? (float) $branch['longitude'] : null,
            'timezone' => $branch['timezone'] ?? null,
        ];
    }

    /**
     * @return array<string, string>|null
     */
    private static function hours(mixed $stored): ?array
    {
        if (is_string($stored) && $stored !== '') {
            $decoded = json_decode($stored, true);
            $stored = is_array($decoded) ? $decoded : null;
        }

        if (! is_array($stored)) {
            return null;
        }

        return array_map(static fn ($value): string => (string) $value, $stored);
    }
}
