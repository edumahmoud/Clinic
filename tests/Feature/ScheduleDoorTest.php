<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The door a clock outside the platform calls to make the schedule run.
 *
 * The deployment is serverless: nothing on the host fires `schedule:run`, so the door is
 * the whole clock. That makes its token the only thing between the internet and a run of
 * every scheduled command, and these tests hold it shut in each of the ways it must be.
 */
final class ScheduleDoorTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_door_is_shut_when_no_token_is_configured(): void
    {
        config(['deliveries.schedule_token' => '']);

        $this->postJson('/api/v1/internal/schedule/run', [], ['X-Schedule-Token' => ''])->assertStatus(403);
    }

    public function test_the_door_is_shut_without_a_token(): void
    {
        config(['deliveries.schedule_token' => 'secret-token']);

        $this->postJson('/api/v1/internal/schedule/run')->assertStatus(403);
    }

    public function test_the_door_is_shut_for_a_wrong_token(): void
    {
        config(['deliveries.schedule_token' => 'secret-token']);

        $this->postJson('/api/v1/internal/schedule/run', [], ['X-Schedule-Token' => 'not-the-token'])
            ->assertStatus(403);
    }

    public function test_a_clock_that_sends_a_header_opens_the_door(): void
    {
        config(['deliveries.schedule_token' => 'secret-token']);

        $this->postJson('/api/v1/internal/schedule/run', [], ['X-Schedule-Token' => 'secret-token'])
            ->assertOk()
            ->assertJsonPath('ran', true);
    }

    public function test_a_platform_cron_that_sends_no_header_opens_the_door_with_the_query(): void
    {
        config(['deliveries.schedule_token' => 'secret-token']);

        // Vercel's cron calls a bare URL and sets no header of its own: the token has to
        // be able to travel in the query or that clock can never open the door.
        $this->postJson('/api/v1/internal/schedule/run?token=secret-token')
            ->assertOk()
            ->assertJsonPath('ran', true);
    }
}
