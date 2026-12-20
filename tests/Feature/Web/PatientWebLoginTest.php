<?php

declare(strict_types=1);

namespace Tests\Feature\Web;

use App\Livewire\Login;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * The web signs the clinic's team in. A patient's account is made by the app, and the
 * app is where it signs in: the web says so instead of opening the team's screens.
 */
final class PatientWebLoginTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_a_patient_account_is_refused_with_the_app_message(): void
    {
        $this->account('patient@example.test', 'correct-horse-battery');

        Livewire::test(Login::class)
            ->set('email', 'patient@example.test')
            ->set('password', 'correct-horse-battery')
            ->call('signIn')
            ->assertHasErrors(['email' => __('app.auth.patient_app_only')]);

        $this->assertFalse(Auth::guard('web')->check());
    }

    public function test_a_booking_employee_signs_in(): void
    {
        $user = $this->account('desk@example.test', 'correct-horse-battery');
        $this->member($user, 'booking_employee');

        Livewire::test(Login::class)
            ->set('email', 'desk@example.test')
            ->set('password', 'correct-horse-battery')
            ->call('signIn')
            ->assertHasNoErrors()
            ->assertRedirect(route('app.home'));

        $this->assertTrue(Auth::guard('web')->check());
    }

    public function test_a_doctor_signs_in(): void
    {
        $user = $this->account('doctor@example.test', 'correct-horse-battery');
        $this->member($user, 'doctor');

        Livewire::test(Login::class)
            ->set('email', 'doctor@example.test')
            ->set('password', 'correct-horse-battery')
            ->call('signIn')
            ->assertHasNoErrors();

        $this->assertTrue(Auth::guard('web')->check());
    }

    public function test_a_platform_administrator_signs_in_without_a_clinic(): void
    {
        $user = $this->account('owner@example.test', 'correct-horse-battery');

        DB::table('platform_role_assignments')->insert([
            'id' => (string) Str::uuid(),
            'user_id' => (string) $user->id,
            'role' => 'platform_admin',
            'status' => 'active',
            'starts_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Livewire::test(Login::class)
            ->set('email', 'owner@example.test')
            ->set('password', 'correct-horse-battery')
            ->call('signIn')
            ->assertHasNoErrors();

        $this->assertTrue(Auth::guard('web')->check());
    }

    private function account(string $email, string $password): User
    {
        return User::query()->create([
            'name' => 'Fixture Account',
            'email' => $email,
            'password' => Hash::make($password),
            'account_status' => 'active',
        ]);
    }

    private function member(User $user, string $role): void
    {
        $provider = $this->makeProvider();
        $membershipId = $this->makeMembership($provider, (string) $user->id);

        DB::table('provider_role_assignments')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $provider,
            'membership_id' => $membershipId,
            'role' => $role,
            'status' => 'active',
            'starts_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
