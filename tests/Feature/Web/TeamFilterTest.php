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
 * The team list is one list in categories: everyone, the doctors, the desk.
 *
 * A doctor carries the specialty the clinic gave them, so the manager reading the list
 * knows what each one does without opening their profile.
 */
final class TeamFilterTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_the_manager_narrows_the_team_to_one_category(): void
    {
        $provider = $this->makeProvider();
        $manager = $this->member($provider, 'provider_supervisor', 'Mona Manager');
        $this->doctor($provider, 'Dr Nour', 'تقويم');
        $this->member($provider, 'booking_employee', 'Sara Reception');

        $this->actingAs(User::query()->findOrFail($manager));

        // The row is what the filter hides. The name alone is not enough to say so any
        // more: the doctor picker on the same page lists every doctor by name, so the
        // address - which only the row carries - is what the assertion reads.
        Livewire::test(ClinicAdmin::class, ['provider' => $provider])
            ->assertSee('dr-nour@example.test')
            ->assertSee('sara-reception@example.test')
            ->assertSee('تقويم')
            ->set('teamFilter', 'doctor')
            ->assertSee('dr-nour@example.test')
            ->assertDontSee('sara-reception@example.test')
            ->set('teamFilter', 'booking_employee')
            ->assertSee('sara-reception@example.test')
            ->assertDontSee('dr-nour@example.test')
            ->set('teamFilter', 'all')
            ->assertSee('dr-nour@example.test')
            ->assertSee('sara-reception@example.test');
    }

    private function member(string $providerId, string $role, string $name): string
    {
        $userId = $this->makeUser();
        DB::table('users')->where('id', $userId)->update([
            'name' => $name,
            'email' => Str::slug($name).'@example.test',
        ]);

        $membershipId = $this->makeMembership($providerId, $userId);

        DB::table('provider_role_assignments')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $providerId,
            'membership_id' => $membershipId,
            'role' => $role,
            'status' => 'active',
            'starts_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $userId;
    }

    private function doctor(string $providerId, string $name, string $specialty): void
    {
        $userId = $this->member($providerId, 'doctor', $name);
        $profile = $this->makeDoctorProfile($userId);

        $specialtyId = (string) Str::uuid();
        DB::table('specialties')->insert([
            'id' => $specialtyId,
            'provider_id' => $providerId,
            'name' => $specialty,
            'sort_order' => 1,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->makeAffiliation($providerId, $profile, null);

        DB::table('doctor_affiliations')
            ->where('provider_id', $providerId)
            ->where('doctor_profile_id', $profile)
            ->update(['specialty_id' => $specialtyId]);
    }
}
