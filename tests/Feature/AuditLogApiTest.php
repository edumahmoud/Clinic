<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * The audit trail of administrative changes.
 *
 * What is checked: an admin write leaves one entry naming the actor, the action and the
 * entity; an update keeps what the row looked like before and after; the supervisor can
 * read the entries and filter them; nobody else can read them; one provider's entries are
 * not visible from another; and the log itself cannot be edited.
 */
final class AuditLogApiTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_creating_a_branch_is_audited_with_its_actor_and_entity(): void
    {
        $provider = $this->makeProvider();
        $supervisor = $this->supervisorFor($provider);
        $this->authenticate($supervisor);

        $branchId = (string) $this->postJson("/api/v1/providers/{$provider}/branches", [
            'code' => 'main', 'name' => 'Main branch', 'city' => 'Cairo', 'timezone' => 'Africa/Cairo',
        ])->assertCreated()->json('branch_id');

        $entry = DB::table('provider_audit_log')->where('provider_id', $provider)->first();

        $this->assertNotNull($entry);
        $this->assertSame('branch.created', $entry->action);
        $this->assertSame('branch', $entry->entity_type);
        $this->assertSame($branchId, $entry->entity_id);
        $this->assertSame($supervisor, $entry->actor_user_id);
        $this->assertSame('provider_supervisor', $entry->actor_role);
        $this->assertSame('Main branch', json_decode((string) $entry->after_state, true)['name']);
    }

    public function test_an_update_keeps_the_row_before_and_after(): void
    {
        $provider = $this->makeProvider();
        $service = $this->makeService($provider);
        $this->authenticate($this->supervisorFor($provider));

        $this->patchJson("/api/v1/providers/{$provider}/services/{$service}", ['name_en' => 'Follow-up'])
            ->assertOk();

        $entry = DB::table('provider_audit_log')->where('action', 'service.updated')->first();

        $this->assertNotNull($entry);
        $this->assertSame('Consultation', json_decode((string) $entry->before_state, true)['name_en']);
        $this->assertSame('Follow-up', json_decode((string) $entry->after_state, true)['name_en']);
    }

    public function test_a_staff_change_is_audited_with_the_grants_it_created(): void
    {
        $provider = $this->makeProvider();
        $this->authenticate($this->supervisorFor($provider));
        $newMember = $this->makeUser();

        $this->postJson("/api/v1/providers/{$provider}/members", [
            'user_id' => $newMember,
            'role' => 'booking_employee',
            'capabilities' => ['reports'],
        ])->assertCreated();

        $entry = DB::table('provider_audit_log')->where('action', 'member.added')->first();

        $this->assertNotNull($entry);
        $this->assertSame('provider_membership', $entry->entity_type);

        /** @var array<string, mixed> $after */
        $after = json_decode((string) $entry->after_state, true);

        $this->assertContains('booking_employee', (array) $after['roles']);
        $this->assertContains('reports', (array) $after['capabilities']);
    }

    public function test_the_supervisor_reads_the_trail_newest_first_and_can_filter_it(): void
    {
        $provider = $this->makeProvider();
        $this->authenticate($this->supervisorFor($provider));

        $branchId = (string) $this->postJson("/api/v1/providers/{$provider}/branches", [
            'code' => 'main', 'name' => 'Main branch',
        ])->assertCreated()->json('branch_id');

        $this->postJson("/api/v1/providers/{$provider}/services", [
            'service_code' => 'consult', 'name_ar' => 'استشارة', 'name_en' => 'Consultation',
            'booking_letter' => 'C', 'default_duration_minutes' => 30,
        ])->assertCreated();

        $all = $this->getJson("/api/v1/providers/{$provider}/audit-log")->assertOk();
        $this->assertSame(2, $all->json('meta.total'));

        // Both entries are there. Their order within the same second is not asserted
        // here; the newest-first ordering is checked below with a row of known age.
        $actions = array_map(
            static fn (array $row): string => (string) $row['action'],
            (array) $all->json('data'),
        );
        sort($actions);
        $this->assertSame(['branch.created', 'service.created'], $actions);

        DB::table('provider_audit_log')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $provider,
            'actor_user_id' => null,
            'actor_role' => 'system',
            'action' => 'provider.created',
            'entity_type' => 'provider',
            'entity_id' => $provider,
            'occurred_at' => now()->subDay(),
        ]);

        $ordered = $this->getJson("/api/v1/providers/{$provider}/audit-log")->assertOk();
        $this->assertSame('provider.created', $ordered->json('data.2.action'));

        $branchOnly = $this->getJson("/api/v1/providers/{$provider}/audit-log?entity_type=branch")->assertOk();
        $this->assertSame(1, $branchOnly->json('meta.total'));
        $this->assertSame($branchId, $branchOnly->json('data.0.entity_id'));
    }

    public function test_a_staff_member_without_the_supervisor_role_cannot_read_the_trail(): void
    {
        $provider = $this->makeProvider();
        $member = $this->makeUser();
        $membership = $this->makeMembership($provider, $member);
        $this->makeCapabilityGrant($provider, $membership, 'staff');

        $this->authenticate($member);

        $this->getJson("/api/v1/providers/{$provider}/audit-log")->assertForbidden();
    }

    public function test_another_provider_supervisor_sees_nothing_here(): void
    {
        $provider = $this->makeProvider();
        $this->authenticate($this->supervisorFor($provider));
        $this->postJson("/api/v1/providers/{$provider}/branches", ['code' => 'main', 'name' => 'Main branch'])
            ->assertCreated();

        $other = $this->makeProvider();
        $this->authenticate($this->supervisorFor($other));

        $this->getJson("/api/v1/providers/{$provider}/audit-log")->assertForbidden();
    }

    public function test_the_log_itself_cannot_be_edited(): void
    {
        $provider = $this->makeProvider();
        $this->authenticate($this->supervisorFor($provider));
        $this->postJson("/api/v1/providers/{$provider}/branches", ['code' => 'main', 'name' => 'Main branch'])
            ->assertCreated();

        $this->expectException(QueryException::class);

        DB::table('provider_audit_log')->where('provider_id', $provider)->update(['action' => 'nothing.happened']);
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

    private function authenticate(string $userId): void
    {
        $user = User::query()->findOrFail($userId);

        $this->app['auth']->forgetGuards();

        $this->withToken((string) $user->createToken('audit-log-test')->plainTextToken);
    }
}
