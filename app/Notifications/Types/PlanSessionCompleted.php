<?php

declare(strict_types=1);

namespace App\Notifications\Types;

use Carbon\CarbonImmutable;

/**
 * A session of a treatment plan is done.
 *
 * Only a visit that hangs on a plan item says anything: an ordinary completed visit stays
 * silent, which is what the patient has today. The message says which session it was and
 * where the plan stands, and when the next one is already booked it names its time - that
 * is the thing the patient wants to know. A plan with nothing left gets a closing line and
 * nothing more.
 */
final class PlanSessionCompleted implements NotificationType, TriggeredByEvent
{
    public function key(): string
    {
        return 'plan.session_completed';
    }

    public function eventType(): string
    {
        return 'appointment.completed';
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
        // Not a plan session: the type has nothing to say, and the push is skipped.
        if (($payload['plan_item_id'] ?? null) === null) {
            return ['title' => '', 'body' => ''];
        }

        $number = (int) ($payload['session_number'] ?? 0);
        $total = (int) ($payload['sessions_total'] ?? 0);
        $next = $payload['next_session_at'] ?? null;
        $timezone = (string) ($payload['next_session_timezone'] ?? 'Africa/Cairo');

        $nextAt = null;
        if (is_string($next) && $next !== '') {
            $nextAt = CarbonImmutable::parse($next, 'UTC')->setTimezone($timezone);
        }

        if ($locale === 'en') {
            $title = 'Session '.$number.' of '.$total.' is done';
            $body = $nextAt === null
                ? ($number >= $total ? 'That is every session on your plan.' : 'The clinic will book your next session.')
                : 'Your next session is on '.$nextAt->format('l j F').' at '.$nextAt->format('H:i').'.';

            return ['title' => $title, 'body' => $body];
        }

        $title = 'تمت الجلسة '.$number.' من '.$total;
        $body = $nextAt === null
            ? ($number >= $total ? 'هذه آخر جلسة في خطتك.' : 'سيحدد المركز موعد جلستك القادمة.')
            : 'جلستك القادمة يوم '.$nextAt->format('l j F').' الساعة '.$nextAt->format('H:i').'.';

        return ['title' => $title, 'body' => $body];
    }
}
