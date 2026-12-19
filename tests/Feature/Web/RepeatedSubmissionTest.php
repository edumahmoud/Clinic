<?php

declare(strict_types=1);

namespace Tests\Feature\Web;

use App\Livewire\ClinicAdmin;
use App\Models\User;
use App\Support\SubmissionGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * One press, one change.
 *
 * A button on a slow connection stays live under the thumb, and Livewire queues the
 * second press instead of dropping it. These tests are the server's side of that
 * promise: the same rendered page cannot write twice, and the next deliberate press
 * still can.
 */
final class RepeatedSubmissionTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_the_same_press_is_claimed_once(): void
    {
        $key = SubmissionGuard::key('add-branch', 'actor-1', 'page-1');

        $this->assertTrue(SubmissionGuard::claim($key, 'add-branch', 'actor-1'));
        $this->assertFalse(SubmissionGuard::claim($key, 'add-branch', 'actor-1'));

        // A different press is a different key, even a second later.
        $this->assertTrue(SubmissionGuard::claim(SubmissionGuard::key('add-branch', 'actor-1', 'page-2'), 'add-branch', 'actor-1'));
    }

    public function test_a_released_claim_may_be_claimed_again(): void
    {
        $key = SubmissionGuard::key('add-branch', 'actor-1', 'page-1');

        $this->assertTrue(SubmissionGuard::claim($key, 'add-branch', 'actor-1'));
        SubmissionGuard::release($key);

        $this->assertTrue(SubmissionGuard::claim($key, 'add-branch', 'actor-1'));
    }

    public function test_a_second_press_from_the_same_page_adds_no_second_branch(): void
    {
        $provider = $this->makeProvider();
        $this->actingAs(User::query()->findOrFail($this->supervisorFor($provider)));

        $screen = Livewire::test(ClinicAdmin::class, ['provider' => $provider])
            ->set('branchCode', 'giza')
            ->set('branchName', 'Giza branch')
            ->set('branchCity', 'Giza')
            ->set('submission', 'page-1');

        $screen->call('addBranch');

        // The same rendered page presses again: same token, same action.
        $screen->set('submission', 'page-1')->call('addBranch');

        $this->assertSame(1, DB::table('branches')->where('provider_id', $provider)->count());
        $this->assertSame(1, DB::table('submission_tokens')->where('action', 'add-branch')->count());
    }

    public function test_the_next_deliberate_press_after_an_answer_still_writes(): void
    {
        $provider = $this->makeProvider();
        $this->actingAs(User::query()->findOrFail($this->supervisorFor($provider)));

        Livewire::test(ClinicAdmin::class, ['provider' => $provider])
            ->set('branchCode', 'giza')
            ->set('branchName', 'Giza branch')
            ->set('branchCity', 'Giza')
            ->call('addBranch')
            ->set('branchCode', 'maadi')
            ->set('branchName', 'Maadi branch')
            ->set('branchCity', 'Cairo')
            ->call('addBranch');

        $this->assertSame(2, DB::table('branches')->where('provider_id', $provider)->count());
    }

    public function test_two_different_actions_from_the_same_page_are_two_presses(): void
    {
        $provider = $this->makeProvider();
        $this->actingAs(User::query()->findOrFail($this->supervisorFor($provider)));

        Livewire::test(ClinicAdmin::class, ['provider' => $provider])
            ->set('submission', 'page-1')
            ->set('branchCode', 'giza')
            ->set('branchName', 'Giza branch')
            ->set('branchCity', 'Giza')
            ->call('addBranch')
            ->set('submission', 'page-1')
            ->set('serviceCode', 'followup')
            ->set('serviceNameAr', 'متابعة')
            ->set('serviceNameEn', 'Follow-up')
            ->set('serviceDuration', 20)
            ->call('addService');

        $this->assertSame(1, DB::table('branches')->where('provider_id', $provider)->count());
        $this->assertSame(1, DB::table('provider_services')->where('provider_id', $provider)->count());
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
