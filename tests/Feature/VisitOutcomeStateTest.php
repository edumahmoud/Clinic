<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Booking\VisitOutcome;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

/**
 * When a visit stops being upcoming and starts owing the desk an answer.
 *
 * The state is read from the stored times, not from a sweep: a grid drawn at five in the
 * afternoon must show the nine o'clock visit as needing an outcome even if the closer has
 * not run, and a visit that has an outcome keeps it.
 */
final class VisitOutcomeStateTest extends TestCase
{
    private function at(string $moment): DateTimeImmutable
    {
        return new DateTimeImmutable($moment, new \DateTimeZone('UTC'));
    }

    public function test_a_visit_past_its_end_with_no_outcome_needs_one(): void
    {
        $this->assertTrue(VisitOutcome::isMissing('confirmed', '2026-12-25 09:30:00', $this->at('2026-12-25 12:00:00')));
        $this->assertTrue(VisitOutcome::isMissing('checked_in', '2026-12-25 09:30:00', $this->at('2026-12-25 12:00:00')));
        $this->assertTrue(VisitOutcome::isMissing('in_progress', '2026-12-25 09:30:00', $this->at('2026-12-25 12:00:00')));
    }

    public function test_a_visit_still_to_come_does_not(): void
    {
        $this->assertFalse(VisitOutcome::isMissing('confirmed', '2026-12-25 15:00:00', $this->at('2026-12-25 12:00:00')));
    }

    public function test_a_visit_that_already_has_an_outcome_is_left_alone(): void
    {
        foreach (['completed', 'no_show', 'cancelled', 'rescheduled'] as $status) {
            $this->assertFalse(
                VisitOutcome::isMissing($status, '2026-12-25 09:30:00', $this->at('2026-12-25 12:00:00')),
                $status.' must never read as needing an outcome',
            );
        }
    }

    public function test_the_state_is_the_status_until_the_end_passes(): void
    {
        $this->assertSame('confirmed', VisitOutcome::stateOf('confirmed', '2026-12-25 15:00:00', $this->at('2026-12-25 12:00:00')));
        $this->assertSame('needs_outcome', VisitOutcome::stateOf('confirmed', '2026-12-25 09:30:00', $this->at('2026-12-25 12:00:00')));
        $this->assertSame('completed', VisitOutcome::stateOf('completed', '2026-12-25 09:30:00', $this->at('2026-12-25 12:00:00')));
    }
}
