<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Support\Facades\DB;

/**
 * Whether this person wants this event pushed to their phone.
 *
 * The preference is stored per account, category and channel, and the categories are
 * coarser than the events: a cancellation and a reschedule are both about a visit the
 * patient must know about, and a collected payment is not. A category with no row reads
 * as its default, which is why this is the one place the defaults live - the API that
 * shows the switches reads them from here too, so the screen and the sender cannot
 * disagree about what "on" means.
 */
final class PushPreference
{
    /**
     * What a person gets before they have said otherwise.
     *
     * Offers are on: he approved that they go out on push and in-app, with a line in each
     * one saying they can be turned off. What makes that honest is the switch below and the
     * line in the message, not a default that quietly sends nothing.
     */
    /**
     * `visit_completed` is on by the owner's decision (1 January 2027): a visit that ended
     * without the patient - recorded as a no-show - is the one message whose whole point is
     * the phone, because the person is not in the app to see a row. A completed visit shares
     * the category and travels with it. `payment_collected` stays off: nobody asked for it.
     */
    public const PUSH_ON = ['new_booking', 'visit_checked_in', 'visit_completed', 'appointment_reminder', 'offers'];

    /** The event an appointment carries, and the category it belongs to. */
    private const CATEGORIES = [
        'appointment.booked' => 'new_booking',
        'appointment.approved' => 'new_booking',
        'appointment.checked_in' => 'visit_checked_in',
        'appointment.started' => 'visit_checked_in',
        'appointment.completed' => 'visit_completed',
        'appointment.no_show' => 'visit_completed',
        'payment.recorded' => 'payment_collected',
        'appointment.reminder' => 'appointment_reminder',
        'appointment.cancelled' => 'appointment_reminder',
        'appointment.rescheduled' => 'appointment_reminder',
        'appointment.needs_reschedule' => 'appointment_reminder',
        'appointment.on_its_day' => 'appointment_reminder',
        // An offer is its own category: the switch the app shows is this row, and turning
        // it off removes the person from the audience before the next one is composed.
        'campaign.offer' => 'offers',
    ];

    public function category(string $eventType): ?string
    {
        return self::CATEGORIES[$eventType] ?? null;
    }

    public function defaultFor(string $category): bool
    {
        return in_array($category, self::PUSH_ON, true);
    }

    /**
     * An event with no category is not a push: nothing to switch, nothing to send.
     */
    public function wants(string $userId, string $eventType): bool
    {
        $category = $this->category($eventType);

        if ($category === null) {
            return false;
        }

        $stored = DB::table('user_notification_preferences')
            ->where('user_id', $userId)
            ->where('category', $category)
            ->where('channel', 'push')
            ->value('enabled');

        if ($stored === null) {
            return $this->defaultFor($category);
        }

        return (bool) $stored;
    }
}
