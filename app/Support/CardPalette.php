<?php

declare(strict_types=1);

namespace App\Support;

/**
 * The colours a doctor's card may wear, from the centre's own palette.
 *
 * The choice belongs to the doctor; the palette belongs to the identity. Keeping the
 * list here means the API, the database and the app all refuse the same values, and a
 * card can never be a colour nobody designed for.
 */
final class CardPalette
{
    /** @var list<string> */
    public const COLORS = ['#88D5C9', '#F18357', '#FAC372', '#ADC865', '#E25845', '#C9452F'];

    public static function isAllowed(mixed $value): bool
    {
        return is_string($value) && in_array(self::normalize($value), self::COLORS, true);
    }

    /** Hex is case-insensitive; the palette is written in upper case. */
    public static function normalize(string $value): string
    {
        return strtoupper(trim($value));
    }
}
