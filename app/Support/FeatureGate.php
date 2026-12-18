<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Reads the launch gates in config/gates.php. A gate is a boundary, not a product
 * rule: when it is closed the request is refused, and when it is open the request
 * proceeds and the feature's own rules apply.
 */
final class FeatureGate
{
    public static function enabled(string $gate): bool
    {
        return (bool) config('gates.'.$gate.'.enabled', false);
    }

    public static function message(string $gate): string
    {
        $message = config('gates.'.$gate.'.message');

        return is_string($message) && $message !== ''
            ? $message
            : 'This feature is not enabled yet.';
    }

    /**
     * @return array<int, string>
     */
    public static function all(): array
    {
        /** @var array<string, mixed> $gates */
        $gates = (array) config('gates', []);

        return array_keys($gates);
    }
}
