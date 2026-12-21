<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\Lang;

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
        // The refusal is read by the person using the product, so it is said in their
        // language when lang/{locale}/gates.php has it, and in the config's own English
        // only when it does not.
        $key = 'gates.'.$gate.'.message';

        if (Lang::has($key)) {
            return (string) __($key);
        }

        $message = config('gates.'.$gate.'.message');

        return is_string($message) && $message !== ''
            ? $message
            : __('errors.feature_disabled');
    }

    /** The gate's name in the account's language, and the config's own when it has none. */
    public static function name(string $gate): string
    {
        $key = 'gates.'.$gate.'.name';

        if (Lang::has($key)) {
            return (string) __($key);
        }

        $name = config('gates.'.$gate.'.name');

        return is_string($name) && $name !== '' ? $name : $gate;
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
