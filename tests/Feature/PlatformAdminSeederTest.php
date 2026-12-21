<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\PlatformAdminSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * The first platform administrator is seeded once, from the deployment's own values.
 *
 * Platform authority is not something a route can grant, so it is written by the
 * operator's seed and only while no administrator exists. With no credentials
 * configured nothing is written: there is no default password to discover.
 */
final class PlatformAdminSeederTest extends TestCase
{
    use RefreshDatabase;

    private const EMAIL = 'platform.admin@clinicflow.test';

    private const PASSWORD = 'Platform!Passw0rd2026';

    public function test_the_seeder_writes_one_administrator_and_running_it_again_changes_nothing(): void
    {
        config([
            'platform.admin_email' => self::EMAIL,
            'platform.admin_password' => self::PASSWORD,
        ]);

        $this->seed(PlatformAdminSeeder::class);

        $this->assertSame(1, DB::table('platform_role_assignments')->where('role', 'platform_admin')->count());
        $this->assertSame(1, DB::table('users')->where('email', self::EMAIL)->count());

        $user = User::query()->where('email', self::EMAIL)->firstOrFail();

        $this->assertTrue(Hash::check(self::PASSWORD, (string) $user->password));
        $this->assertFalse((bool) $user->password_change_required);

        $this->seed(PlatformAdminSeeder::class);

        $this->assertSame(1, DB::table('platform_role_assignments')->count());
        $this->assertSame(1, DB::table('users')->where('email', self::EMAIL)->count());
    }

    public function test_nothing_is_seeded_when_the_deployment_has_no_credentials(): void
    {
        config([
            'platform.admin_email' => null,
            'platform.admin_password' => null,
        ]);

        $this->seed(PlatformAdminSeeder::class);

        $this->assertSame(0, DB::table('users')->count());
        $this->assertSame(0, DB::table('platform_role_assignments')->count());
    }

    public function test_the_seeded_administrator_can_reach_the_platform_screen(): void
    {
        config([
            'platform.admin_email' => self::EMAIL,
            'platform.admin_password' => self::PASSWORD,
        ]);

        $this->seed(PlatformAdminSeeder::class);

        $token = (string) $this->postJson('/api/v1/auth/token', [
            'email' => self::EMAIL,
            'password' => self::PASSWORD,
        ])->assertOk()->json('token');

        $this->withToken($token)->getJson('/api/v1/platform/providers')->assertOk();
    }

    public function test_an_existing_account_keeps_its_password_when_the_role_is_granted(): void
    {
        $user = User::query()->create([
            'name' => 'Existing Owner',
            'email' => self::EMAIL,
            'password' => Hash::make('TheirOwn!Passw0rd'),
            'account_status' => 'active',
        ]);

        config([
            'platform.admin_email' => self::EMAIL,
            'platform.admin_password' => self::PASSWORD,
        ]);

        $this->seed(PlatformAdminSeeder::class);

        $user->refresh();

        $this->assertTrue(Hash::check('TheirOwn!Passw0rd', (string) $user->password));
        $this->assertSame(1, DB::table('platform_role_assignments')->where('user_id', (string) $user->id)->count());
    }
}
