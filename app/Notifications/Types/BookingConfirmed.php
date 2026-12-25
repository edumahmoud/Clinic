<?php

declare(strict_types=1);

namespace App\Notifications\Types;

/**
 * The visit is confirmed by a person on the phone.
 *
 * محجوز is not confirmed: a booking is a request, and a person at the call centre decides
 * it. This is the message that follows that decision, and a moved visit is a new visit, so
 * confirming it sends a fresh one.
 */
final class BookingConfirmed implements NotificationType, TriggeredByEvent
{
    public function key(): string
    {
        return 'booking.confirmed';
    }

    public function eventType(): string
    {
        return 'appointment.approved';
    }

    public function category(): string
    {
        return 'new_booking';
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
        $when = (string) ($payload['when'] ?? '');
        $doctor = (string) ($payload['doctor_name'] ?? '');
        $centre = (string) ($payload['centre_name'] ?? '');

        if ($locale === 'en') {
            return [
                'title' => 'Your visit is confirmed',
                'body' => trim(sprintf('%s%s%s', $doctor, $when === '' ? '' : ' · '.$when, $centre === '' ? '' : ' · '.$centre)),
            ];
        }

        return [
            'title' => 'تم تأكيد موعدك',
            'body' => trim(sprintf('%s%s%s', $doctor, $when === '' ? '' : ' · '.$when, $centre === '' ? '' : ' · '.$centre)),
        ];
    }
}
