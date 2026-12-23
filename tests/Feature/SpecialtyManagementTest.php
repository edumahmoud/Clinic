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
 * The clinic's speciality list is managed, not only appended to.
 *
 * A doctor is filed under one of these names and a patient reads the name beside the
 * doctor, so the list has its own screen: read it with the doctors behind each row,
 * rename a row, switch it off, and remove it only when nobody is filed under it.
 */
final class SpecialtyManagementTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_the_list_answers_every_row_with_its_doctor_count(): void
    {
        $provider = $this->makeProvider();
        $active = $this->specialty($provider, 'تقويم', true);
        $this->specialty($provider, 'جراحة', false);

        $doctor = $this->makeDoctorProfile();
        $this->makeAffiliation($provider, $doctor);
        DB::table('doctor_affiliations')->where('provider_id', $provider)->update(['specialty_id' => $active]);

        $this->authenticate($this->staff($provider));

        $response = $this->getJson("/api/v1/providers/{$provider}/specialties");

        $response->assertOk();
        // The switched-off row is still here: the screen manages it, the marketplace hides it.
        $response->assertJsonCount(2, 'data');
        $response->assertJsonPath('data.0.name', 'تقويم');
        $response->assertJsonPath('data.0.is_active', true);
        $response->assertJsonPath('data.0.doctors_count', 1);
        $response->assertJsonPath('data.1.is_active', false);
        $response->assertJsonPath('data.1.doctors_count', 0);
    }

    public function test_a_row_is_renamed_and_switched_off(): void
    {
        $provider = $this->makeProvider();
        $specialty = $this->specialty($provider, 'تقويم', true);
        $this->specialty($provider, 'جراحة', true);

        $this->authenticate($this->staff($provider));

        $this->patchJson("/api/v1/providers/{$provider}/specialties/{$specialty}", [
            'name' => 'تقويم الأسنان',
            'is_active' => false,
        ])->assertOk()->assertJsonPath('updated', true);

        $row = (array) DB::table('specialties')->where('id', $specialty)->first(['name', 'is_active']);
        $this->assertSame('تقويم الأسنان', $row['name']);
        $this->assertSame(0, (int) $row['is_active']);
    }

    public function test_a_name_already_in_the_list_is_refused(): void
    {
        $provider = $this->makeProvider();
        $first = $this->specialty($provider, 'تقويم', true);
        $this->specialty($provider, 'جراحة', true);

        $this->authenticate($this->staff($provider));

        $this->patchJson("/api/v1/providers/{$provider}/specialties/{$first}", ['name' => 'جراحة'])
            ->assertStatus(422)
            ->assertJsonPath('reason', 'specialty_exists');

        $this->assertSame('تقويم', (string) DB::table('specialties')->where('id', $first)->value('name'));
    }

    public function test_a_row_with_doctors_under_it_is_not_deleted(): void
    {
        $provider = $this->makeProvider();
        $used = $this->specialty($provider, 'تقويم', true);
        $free = $this->specialty($provider, 'جراحة', true);

        $doctor = $this->makeDoctorProfile();
        $this->makeAffiliation($provider, $doctor);
        DB::table('doctor_affiliations')->where('provider_id', $provider)->update(['specialty_id' => $used]);

        $this->authenticate($this->staff($provider));

        $this->deleteJson("/api/v1/providers/{$provider}/specialties/{$used}")
            ->assertStatus(422)
            ->assertJsonPath('reason', 'specialty_in_use')
            ->assertJsonPath('doctors_count', 1);

        $this->assertNotNull(DB::table('specialties')->where('id', $used)->first());

        $this->deleteJson("/api/v1/providers/{$provider}/specialties/{$free}")
            ->assertOk()
            ->assertJsonPath('deleted', true);

        $this->assertNull(DB::table('specialties')->where('id', $free)->first());
    }

    public function test_a_member_without_the_staff_grant_cannot_read_the_list(): void
    {
        $provider = $this->makeProvider();
        $this->specialty($provider, 'تقويم', true);

        $user = $this->makeUser();
        $this->makeMembership($provider, $user);
        $this->authenticate($user);

        $this->getJson("/api/v1/providers/{$provider}/specialties")->assertForbidden();
    }

    /** A member holding the staff grant, which is what opens the staff door. */
    private function staff(string $provider): string
    {
        $user = $this->makeUser();
        $membership = $this->makeMembership($provider, $user);
        $this->makeCapabilityGrant($provider, $membership, 'staff');

        return $user;
    }

    private function specialty(string $provider, string $name, bool $active): string
    {
        $id = (string) Str::uuid();

        DB::table('specialties')->insert([
            'id' => $id,
            'provider_id' => $provider,
            'name' => $name,
            'sort_order' => 0,
            'is_active' => $active,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $id;
    }

    private function authenticate(string $userId): void
    {
        $user = User::query()->findOrFail($userId);

        $this->withToken((string) $user->createToken('specialty-management-test')->plainTextToken);
    }
}
