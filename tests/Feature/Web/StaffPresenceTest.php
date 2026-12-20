<?php

declare(strict_types=1);

namespace Tests\Feature\Web;

use App\Livewire\ReceptionDesk;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * Who is on the system now: the booking team's live sessions, read for the manager.
 *
 * Presence is the session row Laravel already writes, so the window is the only rule:
 * inside it the person is available, outside it they are not.
 */
final class StaffPresenceTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_the_manager_sees_the_booking_employee_who_is_on_the_system(): void
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $manager = $this->member($provider, 'provider_supervisor');
        $desk = $this->member($provider, 'booking_employee');

        DB::table('users')->where('id', $desk)->update(['name' => 'Sara Reception']);
        $this->signedIn($desk);

        $this->actingAs(User::query()->findOrFail($manager));

        Livewire::test(ReceptionDesk::class, ['provider' => $provider, 'branch' => $branch])
            ->assertOk()
            ->assertSee(__('app.desk.presence'))
            ->assertSee('Sara Reception')
            ->assertSee(__('app.roles.booking_employee'));
    }

    public function test_the_manager_narrows_the_list_by_name_and_by_role(): void
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $manager = $this->member($provider, 'provider_supervisor');
        $sara = $this->member($provider, 'booking_employee');
        $hoda = $this->member($provider, 'booking_employee');

        DB::table('users')->where('id', $sara)->update(['name' => 'Sara Reception']);
        DB::table('users')->where('id', $hoda)->update(['name' => 'Hoda Desk']);
        $this->signedIn($sara);
        $this->signedIn($hoda);

        $this->actingAs(User::query()->findOrFail($manager));

        Livewire::test(ReceptionDesk::class, ['provider' => $provider, 'branch' => $branch])
            ->set('presenceSearch', 'sara')
            ->assertSee('Sara Reception')
            ->assertDontSee('Hoda Desk')
            ->set('presenceSearch', __('app.roles.booking_employee'))
            ->assertSee('Sara Reception')
            ->assertSee('Hoda Desk')
            ->set('presenceSearch', 'nobody')
            ->assertSee(__('app.desk.presence_no_match'))
            ->assertDontSee('Sara Reception');
    }

    public function test_a_session_older_than_the_window_is_not_available(): void
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $manager = $this->member($provider, 'provider_supervisor');
        $desk = $this->member($provider, 'booking_employee');

        DB::table('users')->where('id', $desk)->update(['name' => 'Sara Reception']);
        $this->signedIn($desk, 40);

        $this->actingAs(User::query()->findOrFail($manager));

        Livewire::test(ReceptionDesk::class, ['provider' => $provider, 'branch' => $branch])
            ->assertOk()
            ->assertSee(__('app.desk.presence'))
            ->assertSee(__('app.desk.presence_empty'))
            ->assertDontSee('Sara Reception');
    }

    public function test_a_doctor_on_the_system_is_not_part_of_the_booking_team(): void
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $manager = $this->member($provider, 'provider_supervisor');
        $doctor = $this->member($provider, 'doctor');

        DB::table('users')->where('id', $doctor)->update(['name' => 'Dr Present']);
        $this->signedIn($doctor);

        $this->actingAs(User::query()->findOrFail($manager));

        Livewire::test(ReceptionDesk::class, ['provider' => $provider, 'branch' => $branch])
            ->assertOk()
            ->assertDontSee('Dr Present');
    }

    public function test_the_desk_employee_does_not_get_the_list(): void
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $manager = $this->member($provider, 'provider_supervisor');
        $desk = $this->member($provider, 'booking_employee');

        DB::table('users')->where('id', $manager)->update(['name' => 'Mona Manager']);
        $this->signedIn($manager);
        $this->signedIn($desk);

        $this->actingAs(User::query()->findOrFail($desk));
        $this->grantOperations($provider, $branch, $desk);

        Livewire::test(ReceptionDesk::class, ['provider' => $provider, 'branch' => $branch])
            ->assertOk()
            ->assertDontSee(__('app.desk.presence'))
            ->assertDontSee('Mona Manager');
    }

    private function member(string $providerId, string $role): string
    {
        $userId = $this->makeUser();
        $membershipId = $this->makeMembership($providerId, $userId);

        DB::table('provider_role_assignments')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $providerId,
            'membership_id' => $membershipId,
            'role' => $role,
            'status' => 'active',
            'starts_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $userId;
    }

    private function signedIn(string $userId, int $minutesAgo = 0): void
    {
        DB::table('sessions')->insert([
            'id' => Str::random(40),
            'user_id' => $userId,
            'payload' => '',
            'last_activity' => now()->subMinutes($minutesAgo)->getTimestamp(),
        ]);
    }

    private function grantOperations(string $providerId, string $branchId, string $userId): void
    {
        $membershipId = (string) DB::table('provider_memberships')
            ->where('provider_id', $providerId)
            ->where('user_id', $userId)
            ->value('id');

        DB::table('provider_capability_assignments')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $providerId,
            'membership_id' => $membershipId,
            'capability' => 'operations',
            'branch_id' => $branchId,
            'status' => 'active',
            'starts_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
