<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Notifications\Outbox;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * A committed event becomes an in-app notification without a scheduler.
 *
 * The live deployment is serverless: nothing runs `schedule:run`, so an event that waits
 * for the scheduled sweep waits forever and the screen that said it sent a message is
 * telling the truth about the database and a lie about the person. The row is therefore
 * drained as soon as the transaction that wrote it commits.
 */
final class NotificationDeliveredWithoutASchedulerTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_an_event_written_now_is_in_the_inbox_now(): void
    {
        $provider = $this->makeProvider();
        $user = $this->makeUser();

        Outbox::record(
            'message.broadcast',
            'provider',
            $provider,
            ['title' => 'إتقان', 'body' => 'رسالة'],
            [$user],
            $provider,
        );

        $this->assertSame(1, DB::table('notifications')->where('user_id', $user)->count());
    }

    public function test_an_event_written_inside_a_transaction_arrives_when_it_commits(): void
    {
        $provider = $this->makeProvider();
        $user = $this->makeUser();

        DB::transaction(static function () use ($provider, $user): void {
            Outbox::record(
                'message.broadcast',
                'provider',
                $provider,
                ['title' => 'إتقان', 'body' => 'رسالة'],
                [$user],
                $provider,
            );

            // Nothing is delivered while the transaction is open.
            self::assertSame(0, DB::table('notifications')->where('user_id', $user)->count());
        });

        $this->assertSame(1, DB::table('notifications')->where('user_id', $user)->count());
    }
}
