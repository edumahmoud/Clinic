<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Notifications\Recipients;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * A delegate is a recipient only inside their grant's window.
 *
 * The `staff` capability decides who else hears about desk events. A grant that has
 * not opened yet, or that has closed, is not a grant, so its holder is not a
 * recipient.
 */
final class NotificationRecipientWindowTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_a_delegate_outside_their_window_is_not_a_recipient(): void
    {
        $provider = $this->makeProvider();
        $supervisor = $this->supervisorFor($provider);

        $future = $this->delegate($provider, startsAt: now()->addDay());
        $expired = $this->delegate($provider, endsAt: now()->subDay());
        $current = $this->delegate($provider, startsAt: now()->subHour(), endsAt: now()->addHour());

        $recipients = Recipients::desk($provider);

        $this->assertContains($supervisor, $recipients);
        $this->assertContains($current, $recipients);
        $this->assertNotContains($future, $recipients);
        $this->assertNotContains($expired, $recipients);
    }

    public function test_a_suspended_membership_is_not_a_recipient(): void
    {
        $provider = $this->makeProvider();
        $delegate = $this->delegate($provider);

        DB::table('provider_memberships')
            ->where('user_id', $delegate)
            ->where('provider_id', $provider)
            ->update(['status' => 'suspended']);

        $this->assertNotContains($delegate, Recipients::desk($provider));
    }

    private function delegate(string $providerId, ?\DateTimeInterface $startsAt = null, ?\DateTimeInterface $endsAt = null): string
    {
        $userId = $this->makeUser();
        $membershipId = $this->makeMembership($providerId, $userId);

        DB::table('provider_capability_assignments')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $providerId,
            'membership_id' => $membershipId,
            'capability' => 'staff',
            'status' => 'active',
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $userId;
    }

    private function supervisorFor(string $providerId): string
    {
        $userId = $this->makeUser();
        $membershipId = $this->makeMembership($providerId, $userId);

        DB::table('provider_role_assignments')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $providerId,
            'membership_id' => $membershipId,
            'role' => 'provider_supervisor',
            'status' => 'active',
            'starts_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $userId;
    }
}
