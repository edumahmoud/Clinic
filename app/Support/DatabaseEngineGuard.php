<?php

declare(strict_types=1);

namespace App\Support;

use RuntimeException;

/**
 * MySQL 8.4 / InnoDB is the only supported engine. Newer Laravel versions merge
 * the framework's default connection list into the application configuration, so
 * "the other drivers are not configured" is not something the config file alone
 * can guarantee. This guard fails the boot instead.
 */
final class DatabaseEngineGuard
{
    public static function assertMysqlIsTheDefault(): void
    {
        $default = config('database.default');

        if ($default !== 'mysql') {
            throw new RuntimeException(
                'ClinicFlow runs on MySQL 8.4 only; database.default must be "mysql", got "'.(is_string($default) ? $default : gettype($default)).'".'
            );
        }
    }
}
