<?php

declare(strict_types=1);

namespace App\Notifications\Types;

/**
 * The patient has arrived and reception has checked them in.
 *
 * The event is the visit's own status change to `checked_in`, which only the desk makes
 * when the person is standing there. Nothing else emits it: a booking is not an arrival,
 * and a doctor starting the visit is a different status.
 */
final class VisitCheckedIn implements NotificationType, TriggeredByEvent
{
    public function key(): string
    {
        return 'visit.checked_in';
    }

    public function eventType(): string
    {
        return 'appointment.checked_in';
    }

    public function category(): string
    {
        return 'visit_checked_in';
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

        if ($locale === 'en') {
            return [
                'title' => 'You are checked in',
                'body' => $doctor === ''
                    ? 'Reception has checked you in. Take a seat, we will call you.'
                    : 'Reception has checked you in for '.$doctor.'. Take a seat, we will call you.',
            ];
        }

        return [
            'title' => 'تم تسجيل وصولك',
            'body' => $doctor === ''
                ? 'الاستقبال سجّل وصولك. اقعد مستريح، هيتم النداء عليك.'
                : 'الاستقبال سجّل وصولك لموعدك مع '.$doctor.'. اقعد مستريح، هيتم النداء عليك.',
        ];
    }
}
