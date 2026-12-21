<?php

declare(strict_types=1);

namespace App\Support;

/**
 * A price as typed, read into minor units exactly.
 *
 * A pound amount is a decimal string until it is stored, and turning it into a float on
 * the way is how a price acquires a fraction of a piastre: 19.99 is not representable,
 * and the rounding it picks up is money the patient or the clinic is short. This reads
 * the digits themselves: whole units and up to two decimals, nothing else accepted.
 */
final class Money
{
    /** The largest amount the screens accept: a million pounds, in piastres. */
    public const MAX_MINOR = 100_000_000;

    public static function toMinor(string $typed): ?int
    {
        $clean = str_replace([',', ' ', "\u{00A0}", "\u{066C}"], '', trim($typed));

        if (preg_match('/^(-)?(\d{1,9})(?:\.(\d{1,2}))?$/', $clean, $parts) !== 1) {
            return null;
        }

        $minor = ((int) $parts[2]) * 100 + (int) str_pad($parts[3] ?? '', 2, '0');

        if ($minor > self::MAX_MINOR) {
            return null;
        }

        return $parts[1] === '-' ? -$minor : $minor;
    }
}
