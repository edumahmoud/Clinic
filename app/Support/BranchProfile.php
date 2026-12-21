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
            'opening_hours' => self::hours($hours),
            'latitude' => isset($branch['latitude']) ? (float) $branch['latitude'] : null,
            'longitude' => isset($branch['longitude']) ? (float) $branch['longitude'] : null,
            'timezone' => $branch['timezone'] ?? null,
        ];
    }

    /**
     * The week, as `['sat' => '09:00-17:00']`.
     *
     * The contract is a flat string per day, and that is what the catalogue writes. A
     * row that carries an object per day - `{"open": "09:00", "close": "17:00"}` - is
     * still a week, and reading it as one is the difference between a branch card and a
     * 500: casting an array to a string is a fatal error, not a value.
     *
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

        $hours = [];

        foreach ($stored as $day => $value) {
            $hours[(string) $day] = self::day($value);
        }

        return $hours;
    }

    /** One day, whichever of the two shapes it arrived in. */
    private static function day(mixed $value): string
    {
        if (is_array($value)) {
            $open = $value['open'] ?? null;
            $close = $value['close'] ?? null;

            if (is_string($open) && is_string($close) && $open !== '' && $close !== '') {
                return $open.'-'.$close;
            }

            // Any other shape still answers as text: a card with an odd line beats a
            // screen that does not open.
            $parts = [];

            foreach ($value as $part) {
                if (is_scalar($part)) {
                    $parts[] = (string) $part;
                }
            }

            return implode(' ', $parts);
        }

        return is_scalar($value) ? (string) $value : '';
    }
}
