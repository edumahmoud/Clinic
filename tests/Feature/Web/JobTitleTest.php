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

        $this->assertSame(
            'كول سنتر',
            (string) DB::table('provider_memberships')
                ->where('provider_id', $provider)
                ->value('job_title')
        );

        $this->assertSame(
            'booking_employee',
            (string) DB::table('provider_role_assignments')
                ->where('provider_id', $provider)
                ->value('role')
        );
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

        $this->assertSame(
            'استقبال',
            (string) DB::table('provider_memberships')
                ->where('provider_id', $provider)
                ->value('job_title')
        );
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
