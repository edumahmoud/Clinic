<?php

declare(strict_types=1);

namespace App\Support;

use Carbon\CarbonImmutable;
use Throwable;

/**
 * A visit's time, written the way the patient reads it.
 *
 * The two formats every message uses live here: the clock alone («6:30 م», twelve hours
 * with the Arabic marker) and the day beside it («الأربعاء 6 يناير · 6:30 م»). The day
 * notice was the one message that printed the stored `H:i` column instead, so the same
 * visit read «18:30» there and «6:30 م» in every other message about it.
 */
final class VisitClock
{
    /**
     * The visit's start in the branch's own clock, or null when there is nothing to read.
     *
     * A value that carries its offset (`2027-01-06T18:30:00+02:00`) is read as it stands;
     * one without is read in the application's clock, which is what the stored columns are.
     */
    public static function at(string $value, ?string $zone = null): ?CarbonImmutable
    {
        if (trim($value) === '') {
            return null;
        }

        try {
            $at = CarbonImmutable::parse($value)->locale('ar');
        } catch (Throwable) {
            return null;
        }

        return is_string($zone) && $zone !== '' ? $at->setTimezone($zone) : $at;
    }

    /** «6:30 م». */
    public static function clock(?CarbonImmutable $at): string
    {
        return $at === null ? '' : $at->translatedFormat('g:i a');
    }

    /** «الأربعاء 6 يناير · 6:30 م». */
    public static function dayAndClock(?CarbonImmutable $at): string
    {
        return $at === null ? '' : $at->translatedFormat('l j F').' · '.self::clock($at);
    }
}
