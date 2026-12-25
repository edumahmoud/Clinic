<?php

declare(strict_types=1);

namespace App\Notifications\Types;

/**
 * The desk pressed «تذكير» on a visit row.
 *
 * One person asking another to remember a visit he already has, so the words carry the
 * three things he needs: the time, the branch and the doctor. It is the same sentence the
 * system's own day-of notice uses, because the patient should not be able to tell which
 * one of them wrote it - and it says nothing about money, because a reminder is not a bill.
 */
final class VisitRemindedByDesk implements NotificationType, TriggeredByEvent
{
    public function key(): string
    {
        return 'visit.reminded_by_desk';
    }

    public function eventType(): string
    {
        return 'appointment.desk_reminder';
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

        $tail = trim(sprintf(
            '%s%s%s',
            $time,
            $doctor === '' ? '' : ' · '.$doctor,
            $branch === '' ? '' : ' · '.$branch,
        ));

        if ($locale === 'en') {
            return [
                'title' => 'A reminder of your appointment',
                'body' => $tail,
            ];
        }

        return [
            'title' => 'تذكير بموعدك',
            'body' => $tail,
        ];
    }
}
