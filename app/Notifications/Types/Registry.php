<?php

declare(strict_types=1);

namespace App\Notifications\Types;

/**
 * Every message the system knows how to send, in one list.
 *
 * The engine asks this registry which types an event triggers and which types a person
 * with a grant may compose. Nothing else in the system keeps a list of messages, so a new
 * one is a line here and a class beside it.
 */
final class Registry
{
    /** @return array<int, NotificationType> */
    public function all(): array
    {
        return [
            new BookingConfirmed,
            new VisitCheckedIn,
            new VisitOnItsDay,
            new VisitRemindedByDesk,
            new VisitMissed,
            new PlanSessionCompleted,
            new Offer,
        ];
    }

    /**
     * The types a committed event triggers.
     *
     * @return array<int, NotificationType>
     */
    public function forEvent(string $eventType): array
    {
        return array_values(array_filter(
            $this->all(),
            static fn (NotificationType $type): bool => $type instanceof TriggeredByEvent
                && $type->eventType() === $eventType,
        ));
    }

    /**
     * The types a person composes and sends, which no event triggers.
     *
     * @return array<int, NotificationType>
     */
    public function composed(): array
    {
        return array_values(array_filter(
            $this->all(),
            static fn (NotificationType $type): bool => $type instanceof ComposedByPerson,
        ));
    }

    public function byKey(string $key): ?NotificationType
    {
        foreach ($this->all() as $type) {
            if ($type->key() === $key) {
                return $type;
            }
        }

        return null;
    }
}
