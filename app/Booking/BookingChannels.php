<?php

declare(strict_types=1);

namespace App\Booking;

/**
 * What a booking says about how it arrived.
 *
 * The centre books from the same console whether the desk or the phone line takes the
 * call, so the console is not the channel: who was sitting at it is. The visit records
 * the booker's post, which is the one fact the phone confirmation needs - a booking the
 * desk took was not a phone call, so there is nothing for the call centre to confirm,
 * while a booking the patient made online is exactly what a call is for.
 */
final class BookingChannels
{
    /** The phone line. Its bookings are confirmed as they are taken. */
    public const CALL_CENTER = 'call_center';

    /**
     * Channels that are not a booking taken at the desk.
     *
     * The patient's own routes and the call centre are here; every staff post that books
     * in person is not, including a post this list has never heard of, so a new post is
     * a desk booking by default rather than a phone one.
     *
     * @var array<int, string>
     */
    private const NOT_DESK = ['web', 'api', 'app', self::CALL_CENTER];

    /**
     * The channels the patient books through alone, with nobody from the centre on the
     * other side: these are the bookings that still owe a confirmation call.
     *
     * The phone line is not one of them. It is not the desk, but it is the centre, and a
     * booking it takes is settled while the patient is still on the call.
     *
     * @return array<int, string>
     */
    public static function patientChannels(): array
    {
        return ['web', 'api', 'app'];
    }

    /** Whether this booking was taken at the desk, in person. */
    public static function takenAtDesk(?string $channel): bool
    {
        return ! in_array((string) $channel, self::NOT_DESK, true);
    }
}
