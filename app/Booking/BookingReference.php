<?php

declare(strict_types=1);

namespace App\Booking;

use Illuminate\Support\Facades\DB;

/**
 * The short reference printed on a booking, next to the UUID that stays the key.
 *
 * The letter is the service's: the centre gives each service one Latin capital, and every
 * reference that service mints starts with it. After the dash comes the service's own
 * count - K-0001 is the first consultation, K-0002 the second, and a cleaning is T-0001
 * because it is a different service counting from its own start. A person reading a
 * reference down the telephone line therefore hears which service the visit is for.
 *
 * Past 9999 the number keeps going rather than wrapping: K-10000, not K-0001 again. A
 * reference is never reused, because a reused one is a wrong patient at the door.
 *
 * A service that has no letter yet mints the old random shape instead of failing: a
 * catalogue gap must not stand between a patient and an appointment.
 */
final class BookingReference
{
    public const PREFIX = 'CF-';

    private const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    private const LENGTH = 6;

    /** Four digits, and the number simply gets longer when it runs out. */
    private const DIGITS = 4;

    /**
     * The next reference for this service, minted inside the booking's own transaction.
     */
    public static function mint(string $providerId, ?string $serviceId): string
    {
        if ($serviceId === null || $serviceId === '') {
            return self::generate();
        }

        // The service row is the counter. Locking it serialises two bookings of the same
        // service that would otherwise read the same number; the lock is released with the
        // booking's transaction, so the number and the appointment commit together.
        $service = DB::table('provider_services')
            ->where('provider_id', $providerId)
            ->where('id', $serviceId)
            ->lockForUpdate()
            ->first(['booking_letter', 'booking_sequence']);

        if ($service === null) {
            return self::generate();
        }

        $letter = $service->booking_letter === null ? '' : (string) $service->booking_letter;

        if ($letter === '') {
            return self::generate();
        }

        $next = (int) $service->booking_sequence + 1;

        // The counter moves, and the service is not edited: `updated_at` stays where the
        // manager left it, because a booking is not a change to the catalogue.
        DB::table('provider_services')
            ->where('provider_id', $providerId)
            ->where('id', $serviceId)
            ->update(['booking_sequence' => $next]);

        return $letter.'-'.str_pad((string) $next, self::DIGITS, '0', STR_PAD_LEFT);
    }

    /**
     * The shape a service without a letter still uses: six characters from an alphabet
     * without I, O, 0 or 1, so it survives being read aloud.
     */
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
