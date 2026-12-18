<?php

declare(strict_types=1);

namespace App\Booking;

use Illuminate\Support\Facades\DB;

/**
 * The short reference printed on a booking, next to the UUID that stays the key.
 *
 * Six characters from an alphabet without I, O, 0 or 1: a person reads it over the
 * phone and types it back without a mistake. Uniqueness is checked before use and
 * enforced again by the unique index on the column.
 */
final class BookingReference
{
    public const PREFIX = 'CF-';

    private const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    private const LENGTH = 6;

    public static function generate(): string
    {
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $candidate = self::PREFIX;

            for ($i = 0; $i < self::LENGTH; $i++) {
                $candidate .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
            }

            if (! DB::table('appointments')->where('booking_reference', $candidate)->exists()) {
                return $candidate;
            }
        }

        throw new \RuntimeException('Could not allocate a booking reference.');
    }
}
