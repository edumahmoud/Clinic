<?php

declare(strict_types=1);

namespace App\Booking;

use Illuminate\Database\DeadlockException;
use Illuminate\Database\QueryException;
use Throwable;

/**
 * Reading the MySQL error number out of a failed write.
 *
 * A lock wait timeout or a deadlock that escapes DB::transaction arrives as
 * Illuminate\Database\DeadlockException, which keeps the driver message but drops
 * the error number, so the number is read back from the message in that case.
 */
final class DatabaseErrors
{
    public const LOCK_WAIT_TIMEOUT = 1205;

    public const DEADLOCK = 1213;

    public const DUPLICATE_ENTRY = 1062;

    public static function driverCode(Throwable $exception): ?int
    {
        if ($exception instanceof QueryException) {
            $code = $exception->errorInfo[1] ?? null;

            return is_int($code) ? $code : null;
        }

        if ($exception instanceof DeadlockException
            && preg_match('/\b(1205|1213)\b/', $exception->getMessage(), $matches) === 1) {
            return (int) $matches[1];
        }

        return null;
    }

    /**
     * Whether the failure is contention that the caller can report as a conflict.
     */
    public static function isConcurrency(Throwable $exception): bool
    {
        return in_array(self::driverCode($exception), [self::LOCK_WAIT_TIMEOUT, self::DEADLOCK], true);
    }
}
