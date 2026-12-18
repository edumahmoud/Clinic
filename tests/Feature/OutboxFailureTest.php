<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Notifications\OutboxDispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * One undeliverable event must not take the batch down with it.
 *
 * A failing event records why, backs off, and after the last attempt is quarantined
 * so the pending scan stops returning it. Everything healthy behind it in the same
 * run still gets delivered.
 */
final class OutboxFailureTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_a_failing_event_does_not_stop_the_batch(): void
    {
        $provider = $this->makeProvider();
        $user = $this->makeUser();

        $poison = $this->event($provider, ['not-a-uuid']);
        $healthy = $this->event($provider, [$user]);

        $result = (new OutboxDispatcher)->dispatch();

        $this->assertSame(2, $result['examined']);
        $this->assertSame(1, $result['delivered']);
        $this->assertSame(1, $result['failed']);

        $this->assertNotNull(DB::table('outbox_events')->where('id', $healthy)->value('processed_at'));

        $failed = (array) DB::table('outbox_events')->where('id', $poison)->first();
        $this->assertNull($failed['processed_at']);
        $this->assertNull($failed['failed_at']);
        $this->assertSame(1, (int) $failed['attempts']);
        $this->assertNotNull($failed['last_error']);
        $this->assertTrue(
            strtotime((string) $failed['available_at']) > time(),
            'a failed event must not be retried immediately'
        );
    }

    public function test_an_event_is_quarantined_after_the_last_attempt(): void
    {
        $provider = $this->makeProvider();
        $poison = $this->event($provider, ['not-a-uuid']);

        // One attempt short of the limit, ready to be tried again now.
        DB::table('outbox_events')->where('id', $poison)->update([
            'attempts' => OutboxDispatcher::MAX_ATTEMPTS - 1,
            'available_at' => now()->subMinute(),
        ]);

        $result = (new OutboxDispatcher)->dispatch();

        $this->assertSame(1, $result['quarantined']);
        $this->assertSame(0, $result['failed']);

        $row = (array) DB::table('outbox_events')->where('id', $poison)->first();
        $this->assertSame(OutboxDispatcher::MAX_ATTEMPTS, (int) $row['attempts']);
        $this->assertNotNull($row['failed_at']);

        // Quarantined means out of the queue: a second run does not pick it up.
        $again = (new OutboxDispatcher)->dispatch();
        $this->assertSame(0, $again['examined']);
    }

    public function test_the_command_reports_every_outcome(): void
    {
        $provider = $this->makeProvider();
        $this->event($provider, [$this->makeUser()]);

        $this->artisan('outbox:dispatch')
            ->expectsOutputToContain('Examined 1 events, delivered 1, skipped 0, failed 0, quarantined 0.')
            ->assertSuccessful();
    }

    /**
     * @param  array<int, string>  $recipients
     */
    private function event(string $providerId, array $recipients): string
    {
        $id = (string) Str::uuid();
        $now = now();

        DB::table('outbox_events')->insert([
            'id' => $id,
            'provider_id' => $providerId,
            'event_type' => 'appointment.booked',
            'aggregate_type' => 'appointment',
            'aggregate_id' => (string) Str::uuid(),
            'payload' => json_encode(['appointment_id' => (string) Str::uuid()], JSON_THROW_ON_ERROR),
            'recipients' => json_encode($recipients, JSON_THROW_ON_ERROR),
            'occurred_at' => $now,
            'available_at' => $now,
            'attempts' => 0,
            'created_at' => $now,
        ]);

        return $id;
    }
}
