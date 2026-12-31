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
 * The person who runs one branch.
 *
 * The owner's approval is narrow on purpose: he books, answers the phone, takes the money
 * and reads the reports for his branch, and the catalogue, its prices and the centre's
 * settings are not his however many grants he is handed. What is tested here is that the
 * grants land on one branch, that a second branch refuses him, and that the price list
 * refuses him even when a supervisor hands him the `staff` grant that would otherwise
 * open it.
 */
final class BranchManagerScopeTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    private const TEMPORARY = 'Temporary-Pass-1';

    public function test_the_preset_lands_on_the_branch_he_runs(): void
    {
        $provider = $this->makeProvider();
        $mine = $this->makeBranch($provider, 'MAIN');
        $this->makeBranch($provider, 'SECOND');

        $this->authenticate($this->supervisor($provider));

        $response = $this->postJson('/api/v1/providers/'.$provider.'/members', [
            'name' => 'Branch Manager One',
            'email' => 'branch.one@clinic.test',
            'password' => self::TEMPORARY,
            'role' => 'branch_manager',
            'preset' => 'branch_manager',
            'branch_id' => $mine,
        ]);

        $response->assertCreated();
        $response->assertJsonPath('roles', ['branch_manager']);

        $membershipId = (string) DB::table('provider_memberships')
            ->where('provider_id', $provider)
            ->where('post', 'branch_manager')
            ->value('id');

        $this->assertNotSame('', $membershipId);

        $grants = DB::table('provider_capability_assignments')
            ->where('provider_id', $provider)
            ->where('membership_id', $membershipId)
            ->orderBy('capability')
            ->get(['capability', 'branch_id'])
            ->map(static fn (object $row): array => [
                'capability' => (string) ((array) $row)['capability'],
                'branch_id' => (string) ((array) $row)['branch_id'],
            ])
            ->all();

        // Every grant on his own branch: none provider-wide, and no finance, so no refund
        // and no void.
        $this->assertSame(
            ['booking', 'calls', 'collection', 'operations', 'reports', 'staff'],
            array_column($grants, 'capability'),
        );

        foreach ($grants as $grant) {
            $this->assertSame($mine, $grant['branch_id']);
        }
    }

    public function test_a_branch_manager_without_a_branch_is_refused(): void
    {
        $provider = $this->makeProvider();
        $this->makeBranch($provider, 'MAIN');
        $this->authenticate($this->supervisor($provider));

        $this->postJson('/api/v1/providers/'.$provider.'/members', [
            'name' => 'Branch Manager Two',
            'email' => 'branch.two@clinic.test',
            'password' => self::TEMPORARY,
            'role' => 'branch_manager',
            'preset' => 'branch_manager',
        ])
            ->assertStatus(422)
            ->assertJsonPath('reason', 'branch_manager_needs_branch');
    }

    public function test_he_reads_his_own_branch_and_is_refused_on_another(): void
    {
        [$provider, $mine, $other, $manager] = $this->hireBranchManager();

        $this->authenticate($manager);

        $this->getJson('/api/v1/providers/'.$provider.'/appointments?branch_id='.$mine)
            ->assertOk();

        // The refusal comes from the controller's own scope check, which answers 403.
        $this->getJson('/api/v1/providers/'.$provider.'/appointments?branch_id='.$other)
            ->assertForbidden();
    }

    public function test_the_prices_the_catalogue_and_a_refund_are_not_his(): void
    {
        [$provider, $mine, , $manager] = $this->hireBranchManager();

        $service = $this->makeService($provider);
        $doctor = $this->makeDoctorProfile();
        $offering = $this->makeOffering($provider, $mine, $doctor, $service);

        $this->authenticate($manager);

        // The price of a visit, on his own branch: refused by the post, not by the branch.
        $this->patchJson('/api/v1/providers/'.$provider.'/offerings/'.$offering, [
            'price_minor' => 50000,
        ])->assertForbidden();

        // A new service in the catalogue.
        $this->postJson('/api/v1/providers/'.$provider.'/services', [
            'service_code' => 'NEW-ONE',
            'name_ar' => 'خدمة جديدة',
            'name_en' => 'New service',
            'default_duration_minutes' => 30,
        ])->assertForbidden();

        // A refund: the finance grant he was never given.
        $this->postJson('/api/v1/providers/'.$provider.'/obligations/'.Str::uuid().'/refunds', [
            'amount_minor' => 1000,
            'reason' => 'خطأ في التحصيل',
        ])->assertForbidden();
    }

    public function test_a_supervisor_still_sets_the_price(): void
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider, 'MAIN');
        $service = $this->makeService($provider);
        $doctor = $this->makeDoctorProfile();
        $offering = $this->makeOffering($provider, $branch, $doctor, $service);

        $this->authenticate($this->supervisor($provider));

        $this->patchJson('/api/v1/providers/'.$provider.'/offerings/'.$offering, [
            'price_minor' => 45000,
        ])->assertOk();
    }

    public function test_he_reads_and_hires_only_in_his_own_branch(): void
    {
        [$provider, $mine, $other, $manager] = $this->hireBranchManager();

        // A receptionist already working in the other branch: not his to see or to touch.
        $foreign = $this->membershipInBranch($provider, $other, 'reception');

        $this->authenticate($manager);

        $team = $this->getJson('/api/v1/providers/'.$provider.'/members')->assertOk();
        $ids = array_column((array) $team->json('data'), 'membership_id');

        $this->assertNotContains($foreign, $ids);

        // An account that already exists, attached with no branch named: the write lands
        // on his branch, not the centre's. Minting a new login stays the supervisor's -
        // the rule that the person who creates the account types its first password is
        // unchanged here, and a branch manager meets it like any other delegate.
        $hired = $this->makeUser();

        $this->postJson('/api/v1/providers/'.$provider.'/members', [
            'user_id' => $hired,
            'confirm_link' => true,
            'role' => 'booking_employee',
            'preset' => 'reception',
        ])->assertCreated();

        $this->postJson('/api/v1/providers/'.$provider.'/members', [
            'name' => 'New Login On His Branch',
            'email' => 'desk.new@clinic.test',
            'password' => self::TEMPORARY,
            'role' => 'booking_employee',
            'preset' => 'reception',
        ])->assertForbidden();
        $hiredMembership = (string) DB::table('provider_memberships')
            ->where('provider_id', $provider)
            ->where('user_id', $hired)
            ->value('id');

        $this->assertSame(
            $mine,
            (string) DB::table('provider_capability_assignments')
                ->where('membership_id', $hiredMembership)
                ->where('capability', 'booking')
                ->value('branch_id'),
        );

        // Attaching a person to somebody else's branch is refused, not silently rewritten.
        $this->postJson('/api/v1/providers/'.$provider.'/members', [
            'user_id' => $this->makeUser(),
            'confirm_link' => true,
            'role' => 'booking_employee',
            'preset' => 'reception',
            'branch_id' => $other,
        ])->assertForbidden();

        // And the member of the other branch is out of reach.
        $this->patchJson('/api/v1/providers/'.$provider.'/members/'.$foreign, [
            'job_title' => 'استقبال',
        ])->assertForbidden();

        // The centre-wide job sets are the manager's, not one branch's.
        $this->putJson('/api/v1/providers/'.$provider.'/roles/reception/capabilities', [
            'capabilities' => ['booking'],
        ])->assertForbidden();
    }

    public function test_he_publishes_his_branch_s_week_and_not_another_branch_s(): void
    {
        [$provider, $mine, $other, $manager] = $this->hireBranchManager();

        $service = $this->makeService($provider);
        $doctor = $this->makeDoctorProfile();
        $this->makeOffering($provider, $mine, $doctor, $service);

        $this->authenticate($manager);

        // His own branch: the branch check passes, so the answer is the payload's own
        // business (a 422 here would be about the week, never about the branch).
        $mineResponse = $this->postJson(
            '/api/v1/providers/'.$provider.'/doctors/'.$doctor.'/branches/'.$mine.'/schedule',
            [],
        );
        $this->assertContains($mineResponse->status(), [200, 422]);

        // Another branch: refused before anything is read.
        $this->postJson(
            '/api/v1/providers/'.$provider.'/doctors/'.$doctor.'/branches/'.$other.'/schedule',
            [],
        )->assertForbidden();
    }

    /**
     * A member who works in one branch, as the centre would have hired them.
     */
    private function membershipInBranch(string $providerId, string $branchId, string $post): string
    {
        $userId = $this->makeUser();
        $membershipId = $this->makeMembership($providerId, $userId);

        DB::table('provider_memberships')->where('id', $membershipId)->update(['post' => $post]);

        DB::table('provider_capability_assignments')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $providerId,
            'membership_id' => $membershipId,
            'capability' => 'booking',
            'source' => 'override',
            'branch_id' => $branchId,
            'status' => 'active',
            'starts_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $membershipId;
    }

    /**
     * @return array{0: string, 1: string, 2: string, 3: string}
     */
    private function hireBranchManager(): array
    {
        $provider = $this->makeProvider();
        $mine = $this->makeBranch($provider, 'MAIN');
        $other = $this->makeBranch($provider, 'SECOND');

        $this->authenticate($this->supervisor($provider));

        $this->postJson('/api/v1/providers/'.$provider.'/members', [
            'name' => 'Branch Manager Three',
            'email' => 'branch.three@clinic.test',
            'password' => self::TEMPORARY,
            'role' => 'branch_manager',
            'preset' => 'branch_manager',
            'branch_id' => $mine,
        ])->assertCreated();

        $managerId = (string) DB::table('users')->where('email', 'branch.three@clinic.test')->value('id');

        // The clinic typed his first password; the flow holds the account until he
        // replaces it. This test is about what his grants reach, not about onboarding.
        DB::table('users')->where('id', $managerId)->update(['password_change_required' => false]);

        return [$provider, $mine, $other, $managerId];
    }

    private function supervisor(string $providerId): string
    {
        $userId = $this->makeUser();
        $membershipId = $this->makeMembership($providerId, $userId);

        DB::table('provider_memberships')->where('id', $membershipId)->update(['post' => 'supervisor']);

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

    private function authenticate(string $userId): void
    {
        $user = User::query()->findOrFail($userId);

        // The guard keeps the user it resolved for the previous token, so a test that
        // signs in twice would keep acting as the first one - which is how a supervisor's
        // 200 was read as the branch manager's.
        $this->app['auth']->forgetGuards();

        $this->withToken((string) $user->createToken('branch-manager-test')->plainTextToken);
    }
}
