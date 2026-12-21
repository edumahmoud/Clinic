<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * The bell in the header counts what the inbox would show.
 */
final class NotificationBadgeTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    private function notification(string $userId, ?string $readAt = null): void
    {
        $eventId = (string) Str::uuid();

        DB::table('outbox_events')->insert([
            'id' => $eventId,
            'provider_id' => null,
            'event_type' => 'message.broadcast',
            'aggregate_type' => 'provider',
            'aggregate_id' => (string) Str::uuid(),
            'payload' => json_encode(['title' => 'رسالة'], JSON_THROW_ON_ERROR),
            'recipients' => json_encode([$userId], JSON_THROW_ON_ERROR),
            'occurred_at' => now(),
            'available_at' => now(),
            'attempts' => 0,
            'created_at' => now(),
        ]);

        DB::table('notifications')->insert([
            'id' => (string) Str::uuid(),
            'user_id' => $userId,
            'provider_id' => null,
            'outbox_event_id' => $eventId,
            'event_type' => 'message.broadcast',
            'payload' => json_encode(['title' => 'رسالة'], JSON_THROW_ON_ERROR),
            'read_at' => $readAt,
            'created_at' => now(),
        ]);
    }

    public function test_the_badge_counts_only_what_is_unread(): void
    {
        $provider = $this->makeProvider();
        $userId = $this->makeUser();
        $this->makeMembership($provider, $userId);

        $this->notification($userId);
        $this->notification($userId, now()->toDateTimeString());

        $this->actingAs(User::query()->findOrFail($userId), 'sanctum');

        // The badge the client draws is the inbox's own unread count, so the count is
        // asked for where the client asks for it: two notifications, one of them read.
        $this->getJson('/api/v1/me/notifications')
            ->assertOk()
            ->assertJsonPath('meta.unread', 1)
            ->assertJsonPath('meta.total', 2);
    }
}
