<?php

declare(strict_types=1);

namespace App\Notifications\Types;

/**
 * The visit is today.
 *
 * Sent once, on the morning of the visit, in the branch's own clock. A visit booked today
 * does not get it - the confirmation is the message that matters there, and a notice that
 * arrives before the person has put the phone down reads as noise.
 */
final class VisitOnItsDay implements NotificationType, TriggeredByEvent
{
    public function key(): string
    {
        return 'visit.day_of';
    }

    public function eventType(): string
    {
        return 'appointment.on_its_day';
    }

    public function category(): string
    {
        return 'appointment_reminder';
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
        $time = (string) ($payload['time'] ?? '');
        $doctor = (string) ($payload['doctor_name'] ?? '');
        $branch = (string) ($payload['branch_name'] ?? '');

        if ($locale === 'en') {
            return [
                'title' => 'Your visit is today',
                'body' => trim(sprintf('%s%s%s', $time, $doctor === '' ? '' : ' · '.$doctor, $branch === '' ? '' : ' · '.$branch)),
            ];
        }

        return [
            'title' => 'زيارتك اليوم',
            'body' => trim(sprintf('%s%s%s', $time, $doctor === '' ? '' : ' · '.$doctor, $branch === '' ? '' : ' · '.$branch)),
        ];
    }
}
