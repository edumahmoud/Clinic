<?php

declare(strict_types=1);

namespace Tests\Feature\Web;

use App\Livewire\ClinicAdmin;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * The clinic's setup screen writes through ProviderCatalogue, the same service the API
 * uses, and opens only for someone the `provider_staff` gate admits.
 */
final class ClinicAdminTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_a_supervisor_adds_a_branch_and_a_service(): void
    {
        $provider = $this->makeProvider();
        $this->actingAs(User::query()->findOrFail($this->supervisorFor($provider)));

        Livewire::test(ClinicAdmin::class, ['provider' => $provider])
            ->set('branchCode', 'giza')
            ->set('branchName', 'Giza branch')
            ->set('branchCity', 'Giza')
            ->call('addBranch')
            ->assertSee(__('app.admin.branch_added'))
            ->set('serviceCode', 'followup')
            ->set('serviceNameAr', 'متابعة')
            ->set('serviceNameEn', 'Follow-up')
            ->set('serviceDuration', 20)
            ->call('addService')
            ->assertSee(__('app.admin.service_added'));

        $branch = (array) DB::table('branches')->where('provider_id', $provider)->where('code', 'GIZA')->first();
        $service = (array) DB::table('provider_services')->where('provider_id', $provider)->where('service_code', 'FOLLOWUP')->first();

        $this->assertNotEmpty($branch);
        $this->assertSame('Giza branch', (string) $branch['name']);
        $this->assertSame(20, (int) $service['default_duration_minutes']);
        $this->assertSame('متابعة', (string) $service['name_ar']);
    }

    public function test_a_plain_member_cannot_open_the_setup_screen(): void
    {
        $provider = $this->makeProvider();
        $member = $this->makeUser();
        $this->makeMembership($provider, $member);
        $this->actingAs(User::query()->findOrFail($member));

        $this->get('/app/admin/'.$provider)->assertForbidden();
    }

    public function test_a_duplicate_branch_code_is_refused_without_a_second_row(): void
    {
        $provider = $this->makeProvider();
        $this->actingAs(User::query()->findOrFail($this->supervisorFor($provider)));

        $screen = Livewire::test(ClinicAdmin::class, ['provider' => $provider])
            ->set('branchCode', 'main')
            ->set('branchName', 'Main branch')
            ->call('addBranch')
            ->set('branchCode', 'main')
            ->set('branchName', 'Main branch again')
            ->call('addBranch')
            ->assertSee(__('app.admin.duplicate'));

        $this->assertSame(1, DB::table('branches')->where('provider_id', $provider)->count());
    }

    public function test_a_supervisor_adds_a_member_through_the_staff_service(): void
    {
        $provider = $this->makeProvider();
        $this->actingAs(User::query()->findOrFail($this->supervisorFor($provider)));

        $employee = $this->makeUser();
        $email = (string) DB::table('users')->where('id', $employee)->value('email');

        Livewire::test(ClinicAdmin::class, ['provider' => $provider])
            ->set('memberEmail', $email)
            ->set('memberRole', 'booking_employee')
            ->call('addMember')
            ->assertSee(__('app.admin.member_added'));

        $membership = DB::table('provider_memberships')
            ->where('provider_id', $provider)
            ->where('user_id', $employee)
            ->value('id');

        $this->assertIsString($membership);
        $this->assertSame(
            'booking_employee',
            (string) DB::table('provider_role_assignments')
                ->where('membership_id', $membership)
                ->where('status', 'active')
                ->value('role'),
        );
    }

    public function test_adding_an_address_with_no_account_is_refused(): void
    {
        $provider = $this->makeProvider();
        $this->actingAs(User::query()->findOrFail($this->supervisorFor($provider)));

        Livewire::test(ClinicAdmin::class, ['provider' => $provider])
            ->set('memberEmail', 'nobody@example.test')
            ->call('addMember')
            ->assertSee(__('app.admin.member_refusals.user_not_found'));

        $this->assertSame(1, DB::table('provider_memberships')->where('provider_id', $provider)->count());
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
