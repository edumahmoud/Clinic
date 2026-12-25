<?php

declare(strict_types=1);

namespace App\Notifications\Types;

/**
 * One kind of message the system can send.
 *
 * A type is a definition, not a branch in the sender: it names the event that triggers
 * it, the category its preference lives under, the channels it may travel on, and the
 * words it carries. Adding the next message means adding a definition here - the engine,
 * the delivery log and the retry behaviour stay as they are.
 */
interface NotificationType
{
    /** The key this type is known by, stable and stored on every delivery. */
    public function key(): string;

    /** The preference category a person can switch off. */
    public function category(): string;

    /** @return array<int, string> */
    public function channels(): array;

    /** Whether a person with no stored preference gets it. */
    public function onByDefault(): bool;

    /**
     * The words, in the language asked for, from the facts the trigger carries.
     *
     * @param  array<string, mixed>  $payload
     * @return array{title: string, body: string}
     */
    public function render(array $payload, string $locale): array;
}
