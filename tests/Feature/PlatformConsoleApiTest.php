<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * The platform console's two reads: the trail across every centre, and the launch gates.
 *
 * Both are the account-level `platform.admin` grant's, so a centre's own supervisor is
 * refused however senior they are inside their clinic.
 */
final class PlatformConsoleApiTest extends TestCase
{
    use DatabaseTransactions;
    use TenantFixtures;

    public function test_the_trail_spans_every_centre_and_names_the_one_it_belongs_to(): void
    {
        $admin = $this->makePlatformAdmin();
        $this->authenticate($admin);

        $first = $this->makeProvider();
        $second = $this->makeProvider();

        $this->makeAuditRow($first, 'member.updated');
        $this->makeAuditRow($second, 'offering.updated');

        $response = $this->getJson('/api/v1/platform/audit-log');

        $response->assertOk();
        $response->assertJsonPath('meta.total', 2);

        /** @var array<int, array<string, mixed>> $rows */
        $rows = (array) $response->json('data');
        $providers = array_map(static fn (array $row): string => (string) $row['provider_id'], $rows);
        $this->assertContains($first, $providers);
        $this->assertContains($second, $providers);

        // The row carries the centre's name, so the console does not have to join again.
        $this->assertNotNull($response->json('data.0.provider_name'));
    }

    public function test_the_trail_can_be_narrowed_to_one_centre(): void
    {
        $this->authenticate($this->makePlatformAdmin());

        $first = $this->makeProvider();
        $second = $this->makeProvider();
        $this->makeAuditRow($first, 'member.updated');
        $this->makeAuditRow($second, 'offering.updated');

        $response = $this->getJson('/api/v1/platform/audit-log?provider_id='.$first);

        $response->assertOk();
        $response->assertJsonPath('meta.total', 1);
        $response->assertJsonPath('data.0.provider_id', $first);
    }

    public function test_a_centre_supervisor_cannot_read_the_platform_trail_or_its_settings(): void
    {
        $context = $this->makeProvider();
        $member = $this->makeUser();
        $this->makeMembership($context, $member);
        $this->authenticate($member);

        $this->getJson('/api/v1/platform/audit-log')->assertForbidden();
        $this->getJson('/api/v1/platform/settings')->assertForbidden();
    }

    public function test_the_settings_report_each_gate_and_that_they_are_not_editable_here(): void
    {
        $this->authenticate($this->makePlatformAdmin());

        $response = $this->getJson('/api/v1/platform/settings');

        $response->assertOk();
        $response->assertJsonPath('editable', false);
        $response->assertJsonPath('reason', 'gates_are_deployment_configuration');

        /** @var array<int, array<string, mixed>> $gates */
        $gates = (array) $response->json('gates');
        $byId = [];

        foreach ($gates as $gate) {
            $byId[(string) $gate['id']] = $gate;
        }

        $this->assertArrayHasKey('G-01', $byId);
        $this->assertArrayHasKey('G-06', $byId);
        $this->assertIsBool($byId['G-01']['enabled']);
        $this->assertNotSame('', (string) $byId['G-01']['message']);
    }

    private function makePlatformAdmin(): string
    {
        $userId = $this->makeUser();

        // The grant is on the account, not on a membership.
        DB::table('platform_role_assignments')->insert([
            'id' => (string) Str::uuid(),
            'user_id' => $userId,
            'role' => 'platform_admin',
            'status' => 'active',
            'starts_at' => now()->subDay(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $userId;
    }

    private function makeAuditRow(string $providerId, string $action): void
    {
        DB::table('provider_audit_log')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $providerId,
            'action' => $action,
            'entity_type' => 'provider_membership',
            'entity_id' => (string) Str::uuid(),
            'branch_id' => null,
            'actor_user_id' => null,
            'actor_role' => 'platform',
            'before_state' => null,
            'after_state' => null,
            'ip_address' => null,
            'occurred_at' => now(),
        ]);
    }

    private function authenticate(string $userId): void
    {
        $user = User::query()->findOrFail($userId);
        $this->withToken((string) $user->createToken('platform-console-test')->plainTextToken);
    }
}
