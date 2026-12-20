<?php

declare(strict_types=1);

namespace Tests\Feature\Web;

use App\Livewire\ClinicAdmin;
use App\Models\User;
use App\Support\StaffPresence;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * The job title names the post; the role still decides what the post may do.
 *
 * A booking employee is one role with two names the clinic uses - reception and the call
 * centre - and a clinic may add a third of its own.
 */
final class JobTitleTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_the_manager_names_the_post_when_adding_a_booking_employee(): void
    {
        $provider = $this->makeProvider();
        $this->actingAs(User::query()->findOrFail($this->supervisor($provider)));

        Livewire::test(ClinicAdmin::class, ['provider' => $provider])
            ->set('memberName', 'Nada Lines')
            ->set('memberEmail', 'nada@example.test')
            ->set('memberPassword', 'a-long-enough-password')
            ->set('memberRole', 'booking_employee')
            ->set('memberJobTitle', 'كول سنتر')
            ->call('addMember')
            ->assertSee(__('app.admin.member_added'));

        // The clinic has two memberships by now - the manager and the person just
        // hired - so the row is read through the account it belongs to.
        $this->assertSame('كول سنتر', $this->jobTitleOf($provider, 'nada@example.test'));

        $this->assertSame('booking_employee', $this->roleOf($provider, 'nada@example.test'));
    }

    public function test_a_booking_employee_without_a_title_is_on_the_desk(): void
    {
        $provider = $this->makeProvider();
        $this->actingAs(User::query()->findOrFail($this->supervisor($provider)));

        Livewire::test(ClinicAdmin::class, ['provider' => $provider])
            ->set('memberName', 'Sara Desk')
            ->set('memberEmail', 'sara@example.test')
            ->set('memberPassword', 'a-long-enough-password')
            ->set('memberRole', 'booking_employee')
            ->set('memberJobTitle', '')
            ->call('addMember');

        $this->assertSame('استقبال', $this->jobTitleOf($provider, 'sara@example.test'));
    }

    public function test_the_presence_list_carries_the_title(): void
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $userId = $this->makeUser();
        $membershipId = $this->makeMembership($provider, $userId);

        DB::table('provider_memberships')
            ->where('id', $membershipId)
            ->update(['job_title' => 'كول سنتر']);

        DB::table('provider_role_assignments')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $provider,
            'membership_id' => $membershipId,
            'role' => 'booking_employee',
            'status' => 'active',
            'starts_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $rows = StaffPresence::available($provider, 'Africa/Cairo');

        $this->assertCount(1, $rows);
        $this->assertSame('كول سنتر', $rows[0]['job_title']);
        $this->assertSame('unavailable', $rows[0]['status']);
    }

    private function jobTitleOf(string $providerId, string $email): string
    {
        return (string) DB::table('provider_memberships as m')
            ->join('users as u', 'u.id', '=', 'm.user_id')
            ->where('m.provider_id', $providerId)
            ->where('u.email', $email)
            ->value('m.job_title');
    }

    private function roleOf(string $providerId, string $email): string
    {
        return (string) DB::table('provider_role_assignments as r')
            ->join('provider_memberships as m', 'm.id', '=', 'r.membership_id')
            ->join('users as u', 'u.id', '=', 'm.user_id')
            ->where('r.provider_id', $providerId)
            ->where('u.email', $email)
            ->value('r.role');
    }

    private function supervisor(string $providerId): string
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
