<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Scheduling\OpeningHours;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

/**
 * The clinic's hours, in every shape the platform has written them, and the one
 * question slot generation asks: is this visit inside them?
 */
final class OpeningHoursTest extends TestCase
{
    public function test_a_plain_day_is_one_window(): void
    {
        $this->assertSame(
            [['from' => '09:00', 'to' => '17:00']],
            OpeningHours::day('09:00-17:00'),
        );
    }

    public function test_a_closed_day_has_no_windows(): void
    {
        $this->assertSame([], OpeningHours::day('closed'));
        $this->assertSame([], OpeningHours::day(['open' => false]));
    }

    public function test_a_day_nobody_wrote_is_unknown_not_closed(): void
    {
        $this->assertNull(OpeningHours::day(null));
        $this->assertNull(OpeningHours::day(''));
    }

    public function test_a_break_splits_the_day_in_two(): void
    {
        $this->assertSame(
            [
                ['from' => '09:00', 'to' => '14:00'],
                ['from' => '16:00', 'to' => '20:00'],
            ],
            OpeningHours::day([
                'open' => '09:00',
                'close' => '20:00',
                'break_start' => '14:00',
                'break_end' => '16:00',
            ]),
        );
    }

    public function test_the_consoles_own_shape_is_read_as_the_windows_it_names(): void
    {
        // What the console writes: a day with a closed flag and its own list of
        // windows. Reading this as an unknown object would make every day of the
        // clinic's week look shut, which is the one answer nobody typed.
        $this->assertSame(
            [
                ['from' => '09:00', 'to' => '13:00'],
                ['from' => '14:00', 'to' => '17:00'],
            ],
            OpeningHours::day([
                'closed' => false,
                'windows' => [
                    ['from' => '09:00', 'to' => '13:00'],
                    ['from' => '14:00', 'to' => '17:00'],
                ],
            ]),
        );

        $this->assertSame([], OpeningHours::day(['closed' => true, 'windows' => []]));
    }

    public function test_a_week_reads_every_shape_it_holds(): void
    {
        $week = OpeningHours::week(json_encode([
            'sat' => '09:00-17:00',
            'fri' => 'closed',
            'thu' => ['open' => '10:00', 'close' => '14:00', 'break_start' => '12:00', 'break_end' => '12:30'],
        ], JSON_THROW_ON_ERROR));

        $this->assertSame([['from' => '09:00', 'to' => '17:00']], $week['sat']);
        $this->assertSame([], $week['fri']);
        $this->assertSame(
            [['from' => '10:00', 'to' => '12:00'], ['from' => '12:30', 'to' => '14:00']],
            $week['thu'],
        );
        $this->assertArrayNotHasKey('sun', $week);
    }

    public function test_a_visit_inside_the_hours_is_allowed_and_outside_is_not(): void
    {
        $week = ['sat' => [['from' => '09:00', 'to' => '17:00']]];

        // 2027-03-06 is a Saturday.
        $inside = CarbonImmutable::parse('2027-03-06 10:00', 'Africa/Cairo');
        $early = CarbonImmutable::parse('2027-03-06 08:00', 'Africa/Cairo');
        $late = CarbonImmutable::parse('2027-03-06 16:45', 'Africa/Cairo');

        $this->assertTrue(OpeningHours::allows($week, $inside, $inside->addMinutes(30)));
        $this->assertFalse(OpeningHours::allows($week, $early, $early->addMinutes(30)));
        // A visit that would run past closing is not offered either.
        $this->assertFalse(OpeningHours::allows($week, $late, $late->addMinutes(30)));
    }

    public function test_a_closed_day_allows_nothing_and_an_unwritten_day_allows_everything(): void
    {
        // 2027-03-05 is a Friday.
        $friday = CarbonImmutable::parse('2027-03-05 10:00', 'Africa/Cairo');

        $this->assertFalse(OpeningHours::allows(
            ['fri' => []],
            $friday,
            $friday->addMinutes(30),
        ));

        // The week says nothing about Friday, so nothing is refused.
        $this->assertTrue(OpeningHours::allows(
            ['sat' => [['from' => '09:00', 'to' => '17:00']]],
            $friday,
            $friday->addMinutes(30),
        ));
    }

    public function test_a_break_is_a_hole(): void
    {
        $week = ['sat' => [['from' => '09:00', 'to' => '14:00'], ['from' => '16:00', 'to' => '20:00']]];
        $duringBreak = CarbonImmutable::parse('2027-03-06 14:30', 'Africa/Cairo');

        $this->assertFalse(OpeningHours::allows($week, $duringBreak, $duringBreak->addMinutes(30)));
    }
}
