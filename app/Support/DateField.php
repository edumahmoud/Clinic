<?php

declare(strict_types=1);

namespace App\Support;

use DateTimeImmutable;

/**
 * A date the screen shows as day/month/year and the row stores as a date.
 *
 * A native date control is drawn in the browser's own language, which put MM/DD/YYYY
 * in front of an Arabic centre. Every screen that takes a date reads the same way here,
 * so the order the centre reads is the order it sees, and the stored value stays ISO.
 */
trait DateField
{
    /** A date as the screen shows it: day, month, year. */
    public static function shownDate(string $iso): string
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $iso);

        return $date === false ? '' : $date->format('d/m/Y');
    }

    /** Day/month/year as typed, an ISO date accepted too, or null when it is not a date. */
    public static function readDate(string $text): ?string
    {
        $text = trim($text);

        if ($text === '') {
            return null;
        }

        foreach (['!d/m/Y', '!d-m-Y', '!Y-m-d'] as $format) {
            $date = DateTimeImmutable::createFromFormat($format, $text);

            if ($date === false) {
                continue;
            }

            $problems = DateTimeImmutable::getLastErrors();

            if (is_array($problems) && ($problems['warning_count'] > 0 || $problems['error_count'] > 0)) {
                continue;
            }

            return $date->format('Y-m-d');
        }

        return null;
    }

    /** What to say about a typed date: null when it is fine or still empty. */
    public static function dateFieldMessage(string $value): ?string
    {
        return trim($value) === '' || self::readDate($value) !== null ? null : __('app.dates.invalid');
    }
}
