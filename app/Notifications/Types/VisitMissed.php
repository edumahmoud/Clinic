<?php

declare(strict_types=1);

namespace App\Notifications\Types;

/**
 * The visit did not happen and the centre recorded it as a no-show.
 *
 * The patient is told, when there is somebody to tell: an account is what a message is
 * addressed to. A patient who booked over the phone and never signed up gets nothing -
 * not a message, and not a notice to the desk in their place, which would be the centre
 * telling itself about its own record.
 *
 * The words name the day and the doctor, because the reason the message exists is that
 * the person may believe they were there: «فات موعدك» with the visit named is what makes
 * the next sentence («احجز من جديد») possible.
 */
final class VisitMissed implements NotificationType, TriggeredByEvent
{
    public function key(): string
    {
        return 'visit.missed';
    }

    public function eventType(): string
    {
        return 'appointment.no_show';
    }

    public function category(): string
    {
        return 'visit_completed';
    }

    public function channels(): array
    {
        return ['in_app', 'push'];
    }

    public function onByDefault(): bool
    {
        return true;
    }

    public function render(array $payload, string $locale): array
    {
        $doctor = (string) ($payload['doctor_name'] ?? '');
        $named = $doctor === '' ? '' : (str_starts_with($doctor, 'د.') ? $doctor : 'د. '.$doctor);
        $when = (string) ($payload['when'] ?? '');
        // The branch is where the patient was expected: a centre with two doors cannot
        // say «فات موعدك» and leave them guessing which one.
        $branch = trim((string) ($payload['branch_name'] ?? ''));

        $line = trim(implode(' · ', array_filter([$named, $branch, $when])));

        if ($locale === 'en') {
            return [
                'title' => 'You missed your visit',
                'body' => $line === ''
                    ? 'The visit was recorded as a no-show. You can book a new one from the app.'
                    : 'The visit with '.$line.' was recorded as a no-show. You can book a new one from the app.',
            ];
        }

        return [
            'title' => 'فات موعدك',
            'body' => $line === ''
                ? 'الزيارة اتسجلت غياب. تقدر تحجز موعد جديد من التطبيق.'
                : 'الزيارة مع '.$line.' اتسجلت غياب. تقدر تحجز موعد جديد من التطبيق.',
        ];
    }
}
