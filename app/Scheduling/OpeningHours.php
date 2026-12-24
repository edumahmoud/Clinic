<?php

declare(strict_types=1);

namespace App\Scheduling;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * When the clinic is open, as opposed to when a doctor works.
 *
 * Two different facts were being kept as one: a doctor's published week says when that
 * doctor sees patients, and the clinic's own hours say when the door is unlocked. A
 * branch open 09:00-17:00 with a doctor scheduled until 20:00 must not offer 19:00, and
 * a branch closed on Friday must not offer Friday at all.
 *
 * The value stored is a week: a day name to that day's hours. One day may be written in
 * any of the shapes the platform has carried or will carry, and all of them mean a list
 * of windows:
 *
 *   "09:00-17:00"                       one window
 *   "closed"                            no windows (the day is shut)
 *   {"open": "09:00", "close": "17:00"} one window
 *   {"open": "09:00", "close": "17:00",
 *    "break_start": "14:00",
 *    "break_end": "16:00"}              two windows: 09:00-14:00 and 16:00-17:00
 *   {"open": false}                     no windows
 *   ["09:00-14:00", "16:00-20:00"]      two windows, written as a list
 *
 * A day the week does not name is unknown, not closed: a clinic that has not filled its
 * hours in yet keeps the behaviour it had before there were any, which is what makes
 * this change safe for every branch that never sets a value.
 */
final class OpeningHours
{
    /** The day names the platform writes, in the order Carbon's dayOfWeek runs. */
    public const DAYS = ['sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat'];

    /**
     * One day's windows. Null when the day is not described at all, an empty list when
     * the day is described as closed.
     *
     * @return list<array{from: string, to: string}>|null
     */
    public static function day(mixed $value): ?array
    {
        if ($value === null) {
            return null;
        }

        if (is_string($value)) {
            $text = trim($value);

            if ($text === '') {
                return null;
            }

            if (in_array(mb_strtolower($text), ['closed', 'shut', 'off'], true)) {
                return [];
            }

            return self::windowsFromText($text);
        }

        if (! is_array($value)) {
            return null;
        }

        // A list of windows, each in any shape: every window it names is one.
        if (array_is_list($value)) {
            $windows = [];

            foreach ($value as $one) {
                foreach (self::day($one) ?? [] as $window) {
                    $windows[] = $window;
                }
            }

            return self::sorted($windows);
        }

        /** @var array<string, mixed> $value */
        if (($value['closed'] ?? false) === true) {
            return [];
        }

        // The shape the console writes: a day with its own list of windows, which
        // is the only shape that can say a midday break. Read it as the windows it
        // names rather than as an unknown object with no hours in it.
        if (isset($value['windows']) && is_array($value['windows'])) {
            $windows = [];

            foreach ($value['windows'] as $one) {
                foreach (self::day($one) ?? [] as $window) {
                    $windows[] = $window;
                }
            }

            return self::sorted($windows);
        }

        $open = self::clock($value['open'] ?? $value['from'] ?? null);
        $close = self::clock($value['close'] ?? $value['to'] ?? null);

        if ($open === null || $close === null) {
            // `{"open": false}` and anything else without a pair is a day with no hours.
            return [];
        }

        $windows = [['from' => $open, 'to' => $close]];

        $breakStart = self::clock($value['break_start'] ?? $value['breakFrom'] ?? null);
        $breakEnd = self::clock($value['break_end'] ?? $value['breakTo'] ?? null);

        if ($breakStart !== null && $breakEnd !== null
            && self::minutes($breakStart) > self::minutes($open)
            && self::minutes($breakEnd) < self::minutes($close)
            && self::minutes($breakEnd) > self::minutes($breakStart)) {
            // A midday break is a hole in the day: the morning and the afternoon are the
            // two windows the day really has.
            $windows = [
                ['from' => $open, 'to' => $breakStart],
                ['from' => $breakEnd, 'to' => $close],
            ];
        }

        return self::sorted($windows);
    }

    /**
     * A stored week, decoded. Day names are lower-cased three-letter keys.
     *
     * @return array<string, list<array{from: string, to: string}>|null>
     */
    public static function week(mixed $stored): array
    {
        if (is_string($stored) && trim($stored) !== '') {
            $decoded = json_decode($stored, true);
            $stored = is_array($decoded) ? $decoded : null;
        }

        if (! is_array($stored)) {
            return [];
        }

        $week = [];

        foreach ($stored as $day => $value) {
            $key = self::dayKey((string) $day);

            if ($key === null) {
                continue;
            }

            $week[$key] = self::day($value);
        }

        return $week;
    }

    /**
     * The week a branch actually keeps: the centre's default, with the branch's own days
     * on top of it. A branch that sets Saturday alone keeps the centre's hours for the
     * other six days.
     *
     * @return array<string, list<array{from: string, to: string}>|null>
     */
    public static function forBranch(string $providerId, ?string $branchId): array
    {
        $provider = self::centreWeekExists()
            ? DB::table('providers')->where('id', $providerId)->value('opening_hours')
            : null;
        $week = self::week($provider);

        if ($branchId === null || $branchId === '') {
            return $week;
        }

        $branch = DB::table('branches')
            ->where('provider_id', $providerId)
            ->where('id', $branchId)
            ->value('opening_hours');

        return self::merge($provider, $branch);
    }

    /**
     * Whether the centre's own week has somewhere to live yet.
     *
     * The column is added by a migration, and a deployment can reach production
     * before that migration runs. Reading a column that is not there is a query
     * that throws, and a thrown query behind a list is an empty screen with no
     * message - the desk reads that as a quiet day. So the platform asks once
     * whether the column exists, and a centre with nowhere to keep a week is a
     * centre that has not written one down: unset, which already means "does not
     * restrict anything".
     */
    public static function centreWeekExists(): bool
    {
        static $exists = null;

        return $exists ??= Schema::hasColumn('providers', 'opening_hours');
    }

    /**
     * The week, as `['sat' => '09:00-17:00']`.
     *
     * The contract is a flat string per day, and that is what the catalogue writes. A
     * row that carries an object per day - `{"open": "09:00", "close": "17:00"}` - is
     * still a week, and reading it as one is the difference between a card and a 500:
     * casting an array to a string is a fatal error, not a value.
     *
     * @return array<string, string>|null
     */
    public static function legacy(mixed $stored): ?array
    {
        if (is_string($stored) && $stored !== '') {
            $decoded = json_decode($stored, true);
            $stored = is_array($decoded) ? $decoded : null;
        }

        if (! is_array($stored)) {
            return null;
        }

        $hours = [];

        foreach ($stored as $day => $value) {
            $hours[(string) $day] = self::dayText($value);
        }

        return $hours;
    }

    /**
     * The week with every day named, so a screen never has to guess which days are
     * missing: `['sat' => ['closed' => false, 'windows' => [['from' => '09:00',
     * 'to' => '17:00']]], ...]`. A day the clinic never wrote is `closed => false` with
     * no windows, which is "not said", not "shut".
     *
     * @return array<string, array{closed: bool, windows: list<array{from: string, to: string}>}>
     */
    public static function normalised(mixed $stored): array
    {
        $week = self::week($stored);
        $days = [];

        foreach (self::DAYS as $day) {
            $windows = $week[$day] ?? null;

            $days[$day] = [
                'closed' => $windows === [],
                'windows' => $windows ?? [],
            ];
        }

        return $days;
    }

    /** One day, whichever of the two shapes it arrived in, as text. */
    private static function dayText(mixed $value): string
    {
        if (is_array($value)) {
            $open = $value['open'] ?? null;
            $close = $value['close'] ?? null;

            if (is_string($open) && is_string($close) && $open !== '' && $close !== '') {
                return $open.'-'.$close;
            }

            // Any other shape still answers as text: a card with an odd line beats a
            // screen that does not open.
            $parts = [];

            foreach ($value as $part) {
                if (is_scalar($part)) {
                    $parts[] = (string) $part;
                }
            }

            return implode(' ', $parts);
        }

        return is_scalar($value) ? (string) $value : '';
    }

    /**
     * The week two stored values add up to: the centre's default, with the branch's own
     * days on top of it. Split out so a caller that already holds both values, as a list
     * that read its branches in one query does, gets the same answer without asking the
     * database twice per row.
     *
     * @return array<string, list<array{from: string, to: string}>|null>
     */
    public static function merge(mixed $centre, mixed $branch): array
    {
        $week = self::week($centre);

        foreach (self::week($branch) as $day => $windows) {
            $week[$day] = $windows;
        }

        return $week;
    }

    /**
     * Whether a visit from `$start` to `$end`, in the branch's own clock, is inside the
     * hours the week names for that day. A day the week does not name is not a refusal.
     *
     * @param  array<string, list<array{from: string, to: string}>|null>  $week
     */
    public static function allows(array $week, CarbonImmutable $startLocal, CarbonImmutable $endLocal): bool
    {
        if ($week === []) {
            return true;
        }

        $key = self::DAYS[$startLocal->dayOfWeek] ?? null;

        if ($key === null || ! array_key_exists($key, $week)) {
            return true;
        }

        $windows = $week[$key];

        if ($windows === null) {
            return true;
        }

        if ($windows === []) {
            return false;
        }

        $from = $startLocal->hour * 60 + $startLocal->minute;
        $to = $endLocal->hour * 60 + $endLocal->minute;
        // A visit that runs past midnight is measured to the end of its own day: the
        // clinic's hours are the day's, and a visit does not borrow tomorrow's.
        if ($endLocal->toDateString() !== $startLocal->toDateString()) {
            $to = 24 * 60;
        }

        foreach ($windows as $window) {
            if ($from >= self::minutes($window['from']) && $to <= self::minutes($window['to'])) {
                return true;
            }
        }

        return false;
    }

    /** A clock reading as `H:i`, or null when the value is not one. */
    private static function clock(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $text = trim($value);

        if (preg_match('/^(\d{1,2}):(\d{2})$/', $text, $parts) !== 1) {
            return null;
        }

        $hour = (int) $parts[1];
        $minute = (int) $parts[2];

        if ($hour > 23 || $minute > 59) {
            return null;
        }

        return sprintf('%02d:%02d', $hour, $minute);
    }

    private static function minutes(string $clock): int
    {
        [$hour, $minute] = array_map('intval', explode(':', $clock));

        return ($hour * 60) + $minute;
    }

    /**
     * `09:00-17:00`, or several of them separated by a comma.
     *
     * @return list<array{from: string, to: string}>
     */
    private static function windowsFromText(string $text): array
    {
        $windows = [];

        foreach (preg_split('/[,،]/u', $text) ?: [] as $piece) {
            $parts = preg_split('/\s*-\s*/', trim($piece));

            if ($parts === false || count($parts) !== 2) {
                continue;
            }

            $from = self::clock($parts[0]);
            $to = self::clock($parts[1]);

            if ($from === null || $to === null || self::minutes($to) <= self::minutes($from)) {
                continue;
            }

            $windows[] = ['from' => $from, 'to' => $to];
        }

        return self::sorted($windows);
    }

    /**
     * @param  list<array{from: string, to: string}>  $windows
     * @return list<array{from: string, to: string}>
     */
    private static function sorted(array $windows): array
    {
        usort($windows, static fn (array $a, array $b): int => self::minutes($a['from']) <=> self::minutes($b['from']));

        return $windows;
    }

    private static function dayKey(string $day): ?string
    {
        $key = mb_strtolower(trim($day));

        if (in_array($key, self::DAYS, true)) {
            return $key;
        }

        $map = [
            'sunday' => 'sun', 'monday' => 'mon', 'tuesday' => 'tue', 'wednesday' => 'wed',
            'thursday' => 'thu', 'friday' => 'fri', 'saturday' => 'sat',
        ];

        return $map[$key] ?? null;
    }
}
