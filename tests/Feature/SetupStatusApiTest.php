<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The first account of a fresh deployment.
 *
 * A deployment with nobody in it answers `needs_setup` and lets one account be made
 * through `auth/register`. The moment that account exists the answer flips and the door
 * is shut on the server, not on a screen.
 */
final class SetupStatusApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_deployment_with_no_accounts_needs_setup(): void
    {
        $this->getJson('/api/v1/setup/status')
            ->assertOk()
            ->assertExactJson(['needs_setup' => true]);
    }

    public function test_the_first_account_can_be_created_and_then_setup_is_over(): void
    {
        $this->postJson('/api/v1/auth/register', [
            'name' => 'مدير العيادة',
            'email' => 'first@example.test',
            'phone' => '+201000000001',
            'password' => 'first-account-password',
        ])->assertCreated();

        $this->getJson('/api/v1/setup/status')
            ->assertOk()
            ->assertExactJson(['needs_setup' => false]);
    }

    public function test_registration_is_refused_once_an_account_exists(): void
    {
        User::query()->create([
            'name' => 'Existing',
            'email' => 'existing@example.test',
            'password' => bcrypt('existing-account-password'),
            'account_status' => 'active',
        ]);

        $this->postJson('/api/v1/auth/register', [
            'name' => 'Stranger',
            'email' => 'stranger@example.test',
            'password' => 'stranger-account-password',
        ])->assertStatus(403)->assertJsonPath('reason', 'setup_complete');

        $this->assertNull(User::query()->where('email', 'stranger@example.test')->first());
    }
}
