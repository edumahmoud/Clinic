<?php

declare(strict_types=1);

namespace Tests\Feature\Web;

use App\Livewire\PlatformBootstrap;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The first platform administrator is made once, from the browser, and the page then
 * stops existing.
 */
final class PlatformBootstrapTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_screen_creates_the_first_platform_admin_and_holds_it_to_the_password_change(): void
    {
        Livewire::test(PlatformBootstrap::class)
            ->set('name', 'Platform Owner')
            ->set('email', 'owner@platform.test')
            ->set('password', 'Temporary!Pass123')
            ->set('passwordConfirmation', 'Temporary!Pass123')
            ->call('create')
            ->assertRedirect(route('password.change'));

        $user = User::query()->where('email', 'owner@platform.test')->firstOrFail();

        $this->assertAuthenticatedAs($user);
        $this->assertSame(1, (int) DB::table('users')->where('id', $user->id)->value('password_change_required'));
        $this->assertSame(1, DB::table('platform_role_assignments')
            ->where('user_id', $user->id)
            ->where('role', 'platform_admin')
            ->where('status', 'active')
            ->count());
    }

    public function test_the_screen_is_gone_once_an_administrator_exists(): void
    {
        $owner = $this->makePlatformAdmin();

        $this->get('/platform/bootstrap')->assertNotFound();

        Livewire::test(PlatformBootstrap::class)->assertNotFound();
    }

    private function makePlatformAdmin(): string
    {
        $id = (string) \Illuminate\Support\Str::uuid();

        DB::table('users')->insert([
            'id' => $id,
            'name' => 'Existing Owner',
            'email' => 'existing@platform.test',
            'account_status' => 'active',
        ]);

        DB::table('platform_role_assignments')->insert([
            'id' => (string) \Illuminate\Support\Str::uuid(),
            'user_id' => $id,
            'role' => 'platform_admin',
            'status' => 'active',
            'starts_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $id;
    }
}
