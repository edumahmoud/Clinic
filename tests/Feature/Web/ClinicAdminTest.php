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
