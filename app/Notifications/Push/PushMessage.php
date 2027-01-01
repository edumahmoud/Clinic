<?php

declare(strict_types=1);

namespace App\Notifications\Push;

use App\Booking\BookingChannels;
use App\Notifications\Types\NotificationType;
use App\Notifications\Types\Registry;
use Carbon\CarbonImmutable;

/**
 * The words on the notification, and what the app opens when it is tapped.
 *
 * The text is built here rather than on the phone because a notification the system
 * draws never reaches the app first: Android shows what the server sent. The centre's
 * patients read Arabic, so the words are Arabic, and the data block carries the ids the
 * app already knows how to follow.
 *
 * An event with nothing worth interrupting somebody for answers null, and no push is
 * sent: a silent gap is better than a notification that says "something happened".
 */
final class PushMessage
{
    /**
     * @param  array<string, mixed>  $payload
     * @return array{title: string, body: string, data: array<string, string>}|null
     */
    public static function for(string $eventType, array $payload): ?array
    {
        $data = self::data($eventType, $payload);

        return match ($eventType) {
            // A booking is a request until a person has rung about it. The centre's own
            // booking is that call - the operator has the patient on the line - so it
            // leaves as the confirmation it already is. One the desk took in person, or
            // the patient made alone, has had no call and says so rather than claiming one.
            'appointment.booked' => self::takenOnThePhone($payload)
                ? [
                    'title' => 'تم تأكيد حجزك',
                    'body' => self::when($payload, 'موعدك مع ').self::reference($payload),
                    'data' => $data,
                ]
                : [
                    'title' => 'تم استلام حجزك',
                    'body' => self::when($payload, 'موعدك مع ').' · سيتم تأكيد الحجز بعد مكالمة الكول سنتر'.self::reference($payload),
                    'data' => $data,
                ],
            // The call centre rang and the patient said yes: the same title the booking
            // carries, with the reference on its own line because that is what the patient
            // is asked for at the door.
            'appointment.approved' => [
                'title' => 'تم تأكيد حجزك',
                'body' => self::when($payload, 'موعدك مع ').self::reference($payload),
                'data' => $data,
            ],
            'appointment.reminder' => [
                'title' => 'تذكير بموعدك',
                'body' => self::when($payload, 'موعدك مع '),
                'data' => $data,
            ],
            // A visit that moved: the patient is told it moved, and told when it moved
            // to. Without this the event fell to the registry, found nothing to say and
            // the push was skipped as `nothing_to_say` - a silent move.
            // A visit moved earlier is not postponed, and «تأجيل» told patients the
            // wrong thing about the wrong direction. One wording for both ways, the new
            // time first, then the time it came from.
            'appointment.rescheduled' => [
                'title' => 'تم تغيير الموعد',
                'body' => 'الموعد الجديد '.self::when($payload, 'مع ').self::was($payload),
                'data' => $data,
            ],
            // The centre could not give the patient the time they asked for. The visit
            // never moved, so the message is about the time they already hold.
            'appointment.reschedule_declined' => [
                'title' => 'ميعادك زي ما هو',
                'body' => 'الوقت اللي طلبته مش متاح، وموعدك الأصلي زي ما هو.',
                'data' => $data,
            ],
            'appointment.cancelled' => [
                'title' => 'تم إلغاء الموعد',
                'body' => self::when($payload, 'الموعد مع ').' اتلغى. تقدر تحجز موعد تاني من التطبيق.',
                'data' => $data,
            ],
            'appointment.needs_reschedule' => [
                'title' => 'الطبيب مش متاح',
                'body' => self::when($payload, 'موعدك مع ').' محتاج وقت تاني. اختار موعد جديد من التطبيق.',
                'data' => $data,
            ],
            'appointment.no_show' => [
                'title' => 'فات موعدك',
                'body' => self::when($payload, 'الزيارة مع ').' اتسجلت غياب. تقدر تحجز موعد جديد من التطبيق.',
                'data' => $data,
            ],
            'appointment.checked_in' => [
                'title' => 'تم تسجيل وصولك',
                'body' => 'الاستقبال سجّل وصولك. اقعد مستريح، هيتم النداء عليك.',
                'data' => $data,
            ],
            'message.broadcast' => self::broadcast($payload, $data),
            // A composed offer is not triggered by anything: a person wrote the words, so
            // no event maps to it and the event map has nothing to say for it. The type the
            // composer used carries them, and it is asked by its own key. Without this the
            // offer was written, delivered in-app, and skipped at push as `nothing_to_say`.
            'campaign.offer' => self::words((new Registry)->byKey('offer'), $payload, $data),
            // Anything the registry defines and this map has not learned yet: the type
            // owns the words, so a new message does not need a case here to be pushed.
            default => self::fromRegistry($eventType, $payload, $data),
        };
    }

    /**
     * The words a registered type carries, for an event this map has no case for.
     *
     * @param  array<string, mixed>  $payload
     * @param  array<string, string>  $data
     * @return array{title: string, body: string, data: array<string, string>}|null
     */
    private static function fromRegistry(string $eventType, array $payload, array $data): ?array
    {
        foreach ((new Registry)->forEvent($eventType) as $type) {
            $words = self::words($type, $payload, $data);

            if ($words !== null) {
                return $words;
            }
        }

        return null;
    }

    /**
     * The words one registered type carries, or null when it has nothing to say.
     *
     * @param  array<string, mixed>  $payload
     * @param  array<string, string>  $data
     * @return array{title: string, body: string, data: array<string, string>}|null
     */
    private static function words(?NotificationType $type, array $payload, array $data): ?array
    {
        if ($type === null) {
            return null;
        }

        $words = $type->render($payload, 'ar');
        // render() answers with both keys as strings, so there is nothing to coalesce.
        $title = trim($words['title']);
        $body = trim($words['body']);

        if ($title === '' && $body === '') {
            return null;
        }

        return ['title' => $title, 'body' => $body, 'data' => $data];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, string>  $data
     * @return array{title: string, body: string, data: array<string, string>}
     */
    private static function broadcast(array $payload, array $data): array
    {
        $title = trim((string) ($payload['title'] ?? ''));
        $body = trim((string) ($payload['body'] ?? ''));

        return [
            'title' => $title === '' ? 'إتقان' : $title,
            'body' => $body === '' ? 'عندك رسالة جديدة من المركز.' : $body,
            'data' => $data,
        ];
    }

    /**
     * "د. هالة منصور · الأربعاء ١٠ مارس · ١٠:٣٠ ص", from what the event carries.
     *
     * @param  array<string, mixed>  $payload
     */
    /**
     * Whether the booking was taken on the phone.
     *
     * The desk and the phone line book from the same console, so the channel the visit
     * records is the one fact that separates them. A call-centre booking already had its
     * call; telling that patient a call is still coming promises something that has
     * already happened.
     *
     * @param  array<string, mixed>  $payload
     */
    private static function takenOnThePhone(array $payload): bool
    {
        return ($payload['booking_channel'] ?? null) === BookingChannels::CALL_CENTER;
    }

    /**
     * The time the visit came from, on the same line as the new one.
     *
     * A lock screen has room for one line, so the old time is named only as precisely as
     * it needs to be: the clock when the visit moved within its day, the day as well when
     * it moved to another one.
     *
     * @param  array<string, mixed>  $payload
     */
    private static function was(array $payload): string
    {
        $previous = trim((string) ($payload['previous_starts_at'] ?? ''));

        if ($previous === '') {
            return '';
        }

        try {
            $old = self::at($payload, $previous);
        } catch (\Throwable) {
            return '';
        }

        $now = trim((string) ($payload['starts_at'] ?? ''));
        $sameDay = false;

        if ($now !== '') {
            try {
                $sameDay = self::at($payload, $now)->isSameDay($old);
            } catch (\Throwable) {
                $sameDay = false;
            }
        }

        $spoken = $sameDay
            ? $old->translatedFormat('g:i a')
            : $old->translatedFormat('l j F').' · '.$old->translatedFormat('g:i a');

        return ' · كان '.$spoken;
    }

    /**
     * The booking's own reference, on its own line, when the event carries one.
     *
     * @param  array<string, mixed>  $payload
     */
    private static function reference(array $payload): string
    {
        $reference = trim((string) ($payload['booking_reference'] ?? ''));

        return $reference === '' ? '' : "\nرقم الحجز: ".$reference;
    }

    /**
     * A visit's clock in the branch's own timezone.
     *
     * The payload carries `starts_at` as the stored column, which is UTC. Formatting it
     * where it stands put a 16:30 Cairo visit on a lock screen as 2:30 PM - two hours
     * early - while the console and the in-app notice both said 16:30. Every clock in a
     * notification is the time the patient is expected, so it is read in the branch's
     * timezone, exactly as the in-app sentence does.
     *
     * @param  array<string, mixed>  $payload
     */
    private static function at(array $payload, string $value): CarbonImmutable
    {
        $at = CarbonImmutable::parse($value, 'UTC')->locale('ar');
        $zone = $payload['branch_timezone'] ?? null;

        return is_string($zone) && $zone !== '' ? $at->setTimezone($zone) : $at;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private static function when(array $payload, string $lead): string
    {
        $doctor = trim((string) ($payload['doctor_name'] ?? ''));
        // A doctor is «د. فلان» wherever a patient reads the name: the title is part of
        // the name, not a courtesy the message may drop.
        $named = $doctor === '' ? '' : (str_starts_with($doctor, 'د.') ? $doctor : 'د. '.$doctor);
        $line = $named === '' ? trim($lead) : $lead.$named;

        $startsAt = (string) ($payload['starts_at'] ?? '');

        if ($startsAt === '') {
            return $line;
        }

        try {
            $start = self::at($payload, $startsAt);
        } catch (\Throwable) {
            return $line;
        }

        // Where the patient is going is part of the appointment, not decoration: a
        // centre with two branches sent people to the wrong door by naming the doctor
        // and the hour alone. The name is the branch's own, as the centre wrote it.
        $branch = trim((string) ($payload['branch_name'] ?? ''));

        if ($branch !== '') {
            $line .= ' · '.$branch;
        }

        // The clock the app reads everywhere: twelve hours with ص/م. A notification is
        // the worst place to switch to a 24-hour clock.
        return $line.' · '.$start->translatedFormat('l j F').' · '.$start->translatedFormat('g:i a');
    }

    /**
     * What the app needs to open the right screen, and nothing else: no name, no phone,
     * nothing that would be readable on a lock screen.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, string>
     */
    private static function data(string $eventType, array $payload): array
    {
        $data = ['event_type' => $eventType];

        foreach (['appointment_id', 'booking_reference'] as $key) {
            $value = trim((string) ($payload[$key] ?? ''));

            if ($value !== '') {
                $data[$key] = $value;
            }
        }

        return $data;
    }
}
