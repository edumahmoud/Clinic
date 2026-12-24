<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Support\ScheduleSweep;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * Who is allowed to make the schedule run.
 *
 * The sweep rides on the console's traffic, so the questions that matter are the ones
 * that keep it off everything else: a patient's request must never pay for it, the
 * clock's own door must never recurse into it, and two requests in the same minute must
 * not both dispatch it. Nothing here runs `schedule:run`; that is the point.
 */
final class OpportunisticScheduleTest extends TestCase
{
    private ScheduleSweep $sweep;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        config([
            'schedule.opportunistic' => true,
            'schedule.opportunistic_interval_seconds' => 60,
        ]);

        $this->sweep = new ScheduleSweep();
    }

    public function test_the_console_carries_the_sweep(): void
    {
        $this->assertTrue(
            $this->sweep->carriesConsoleTraffic(Request::create('/api/v1/providers/abc/appointments', 'GET'))
        );
    }

    public function test_the_patient_app_never_carries_the_sweep(): void
    {
        $this->assertFalse(
            $this->sweep->carriesConsoleTraffic(Request::create('/api/v1/patient/appointments', 'GET'))
        );
    }

    public function test_the_public_marketplace_never_carries_the_sweep(): void
    {
        $this->assertFalse(
            $this->sweep->carriesConsoleTraffic(Request::create('/api/v1/marketplace/providers', 'GET'))
        );
    }

    public function test_the_auth_doors_never_carry_the_sweep(): void
    {
        $this->assertFalse(
            $this->sweep->carriesConsoleTraffic(Request::create('/api/v1/auth/login', 'POST'))
        );
    }

    public function test_the_clock_door_never_carries_the_sweep(): void
    {
        $this->assertFalse(
            $this->sweep->carriesConsoleTraffic(Request::create('/api/v1/internal/schedule/run', 'POST'))
        );
    }

    public function test_a_preflight_never_carries_the_sweep(): void
    {
        $this->assertFalse(
            $this->sweep->carriesConsoleTraffic(Request::create('/api/v1/providers/abc/appointments', 'OPTIONS'))
        );
    }

    public function test_a_second_request_inside_the_interval_does_not_run_again(): void
    {
        $now = 1_800_000_000;

        $this->assertTrue($this->sweep->due($now), 'the first request after a quiet spell runs');

        $this->sweep->markRunning($now);

        $this->assertFalse($this->sweep->due($now + 1), 'one second later is too soon');
        $this->assertFalse($this->sweep->due($now + 59), 'the interval has not passed');
        $this->assertTrue($this->sweep->due($now + 60), 'a minute later it may run again');
    }

    public function test_the_switch_turns_it_off(): void
    {
        config(['schedule.opportunistic' => false]);

        $this->assertFalse($this->sweep->enabled());
    }

    public function test_the_interval_has_a_floor(): void
    {
        config(['schedule.opportunistic_interval_seconds' => 1]);

        $this->assertSame(30, $this->sweep->intervalSeconds());
    }
}
