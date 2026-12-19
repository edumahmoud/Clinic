<?php

declare(strict_types=1);

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * How the screens print a number, a date and a time.
 *
 * One place decides it: Arabic-Indic digits, an Arabic month name, and a range that keeps
 * its reading order under RTL. Every screen calls these instead of formatting inline, so
 * a table cannot end up with a Latin date on one screen and an Arabic one on the next.
 */
final class Display
{
    /** @var array<int, string> */
    private const DIGITS = ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'];

    /** @var array<int, string> */
    private const MONTHS = [
        1 => 'يناير',
        2 => 'فبراير',
        3 => 'مارس',
        4 => 'أبريل',
        5 => 'مايو',
        6 => 'يونيو',
        7 => 'يوليو',
        8 => 'أغسطس',
        9 => 'سبتمبر',
        10 => 'أكتوبر',
        11 => 'نوفمبر',
        12 => 'ديسمبر',
    ];

    private const ISOLATE_START = "\u{2066}";

    private const ISOLATE_END = "\u{2069}";

    /** Latin digits become Arabic-Indic ones; everything else is left alone. */
    public static function digits(string $value): string
    {
        return str_replace(
            ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'],
            self::DIGITS,
            $value,
        );
    }

    /** A whole number, as a table cell prints it. */
    public static function number(int|float $value, int $decimals = 0): string
    {
        return self::digits(number_format($value, $decimals, '٫', '٬'));
    }

    /** Money from minor units: 90000 → ٩٠٠٫٠٠. */
    public static function money(int $minor, int $decimals = 2): string
    {
        return self::digits(number_format($minor / 100, $decimals, '٫', '٬'));
    }

    /** A date as the Arabic screen writes it: ١٩ ديسمبر ٢٠٢٦. */
    public static function date(string $moment, string $timezone = 'Africa/Cairo'): string
    {
        $at = CarbonImmutable::parse($moment, str_contains($moment, 'Z') ? 'UTC' : 'UTC')
            ->setTimezone($timezone);

        return self::digits($at->format('j')).' '.self::MONTHS[(int) $at->format('n')].' '.self::digits($at->format('Y'));
    }

    /** A clock time on its own: ٠٩:١٩. */
    public static function time(string $moment, string $timezone = 'Africa/Cairo'): string
    {
        return self::digits(
            CarbonImmutable::parse($moment, 'UTC')->setTimezone($timezone)->format('H:i'),
        );
    }

    /** A time already written as H:i, with its digits converted. */
    public static function clock(string $clock): string
    {
        return self::digits($clock);
    }

    /**
     * Two times as one range: ٠٩:١٩ – ٠٩:٤٩.
     *
     * The isolates hold the run together so RTL cannot put the end before the start.
     */
    public static function timeRange(string $from, string $to): string
    {
        return self::ISOLATE_START.self::clock($from).' – '.self::clock($to).self::ISOLATE_END;
    }

    /** A date and a time, date first: ١٩ ديسمبر ٢٠٢٦ · ٠٩:١٩. */
    public static function dateTime(string $moment, string $timezone = 'Africa/Cairo'): string
    {
        return self::date($moment, $timezone).' · '.self::time($moment, $timezone);
    }

    /** Two dates as one range, in reading order. */
    public static function dateRange(string $from, string $to, string $timezone = 'Africa/Cairo'): string
    {
        return self::ISOLATE_START
            .self::date($from.' 12:00:00', $timezone)
            .' – '
            .self::date($to.' 12:00:00', $timezone)
            .self::ISOLATE_END;
    }
}
