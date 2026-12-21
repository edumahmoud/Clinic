<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The first account of a fresh deployment, and the door that never closes.
 *
 * A deployment with nobody in it answers `needs_setup` and lets one administrator be made
 * through `setup/admin`. The moment that account exists the answer flips and that door
 * shuts. A patient's own registration is a different door and stays open: the product
 * needs patients to sign themselves up from their phone, whatever the deployment holds.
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

    public function test_the_first_administrator_is_made_and_the_deployment_is_set_up(): void
    {
        $this->postJson('/api/v1/setup/admin', [
            'name' => 'مدير العيادة',
            'email' => 'first@example.test',
            'phone' => '+201000000001',
            'password' => 'first-account-password',
        ])->assertCreated();

        $this->getJson('/api/v1/setup/status')
            ->assertOk()
            ->assertExactJson(['needs_setup' => false]);
    }

    public function test_a_second_administrator_is_refused_and_nothing_is_created(): void
    {
        User::query()->create([
            'name' => 'Existing',
            'email' => 'existing@example.test',
            'password' => bcrypt('existing-account-password'),
            'account_status' => 'active',
        ]);

        $this->postJson('/api/v1/setup/admin', [
            'name' => 'Second',
            'email' => 'second@example.test',
            'password' => 'second-account-password',
        ])->assertStatus(403)->assertJsonPath('reason', 'setup_complete');

        $this->assertNull(User::query()->where('email', 'second@example.test')->first());
    }

    public function test_a_patient_can_still_register_after_the_deployment_is_set_up(): void
    {
        User::query()->create([
            'name' => 'Existing',
            'email' => 'existing@example.test',
            'password' => bcrypt('existing-account-password'),
            'account_status' => 'active',
        ]);

        $this->postJson('/api/v1/auth/register', [
            'name' => 'مريض جديد',
            'email' => 'patient@example.test',
            'phone' => '+201000000009',
            'password' => 'patient-account-password',
        ])->assertCreated();

        $patient = User::query()->where('email', 'patient@example.test')->firstOrFail();
        $this->assertSame('active', $patient->account_status);
        // A patient's own account carries no membership: it is a patient, not staff.
        $this->assertSame(0, DB::table('provider_memberships')->where('user_id', $patient->id)->count());
    }

    public function test_registration_refuses_to_make_staff(): void
    {
        $this->postJson('/api/v1/auth/register', [
            'name' => 'Stranger',
            'email' => 'stranger@example.test',
            'password' => 'stranger-account-password',
            'role' => 'provider_supervisor',
        ])->assertStatus(422)->assertJsonValidationErrors('role');

        $this->assertNull(User::query()->where('email', 'stranger@example.test')->first());
    }
}
