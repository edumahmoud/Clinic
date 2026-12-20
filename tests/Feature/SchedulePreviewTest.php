<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Scheduling\SlotGenerator;
use Tests\TestCase;

/**
 * The number a manager sees before publishing a week.
 *
 * The count is the generator's own arithmetic: ten to five at half an hour is fourteen
 * visits, at an hour it is seven, and a lunch break takes the visits it covers out of
 * both numbers.
 */
final class SchedulePreviewTest extends TestCase
{
    public function test_a_ten_to_five_day_at_half_an_hour_holds_fourteen_visits(): void
    {
        $this->assertSame(14, SlotGenerator::countForDay('10:00', '17:00', null, null, 30));
    }

    public function test_the_same_day_at_an_hour_holds_seven(): void
    {
        $this->assertSame(7, SlotGenerator::countForDay('10:00', '17:00', null, null, 60));
    }

    public function test_a_break_takes_its_visits_out_of_the_count(): void
    {
        // 13:00-14:00 is a hole in the window, so the two half-hour visits inside it go.
        $this->assertSame(12, SlotGenerator::countForDay('10:00', '17:00', '13:00', '14:00', 30));
    }

    public function test_a_day_that_ends_before_it_starts_holds_nothing(): void
    {
        $this->assertSame(0, SlotGenerator::countForDay('17:00', '10:00', null, null, 30));
    }
}
