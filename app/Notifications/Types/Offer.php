<?php

declare(strict_types=1);

namespace App\Notifications\Types;

/**
 * An offer the centre composed, sent to the patients it chose.
 *
 * The words are the person's own, so this type carries no template of its own: it names
 * the channels and the category, and the campaign supplies the text. It travels on push
 * and in-app only, and it is off until a person leaves it on - an offer nobody asked for
 * is how a sender gets blocked.
 */
final class Offer implements NotificationType, ComposedByPerson
{
    public function key(): string
    {
        return 'offer';
    }

    public function category(): string
    {
        return 'offers';
    }

    public function channels(): array
    {
        return ['in_app', 'push'];
    }

    public function onByDefault(): bool
    {
        return false;
    }

    public function render(array $payload, string $locale): array
    {
        return [
            'title' => (string) ($payload['title'] ?? ''),
            'body' => (string) ($locale === 'en' ? ($payload['body_en'] ?? $payload['body_ar'] ?? '') : ($payload['body_ar'] ?? '')),
        ];
    }
}
