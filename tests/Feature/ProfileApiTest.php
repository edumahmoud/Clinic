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
 * The caller's own patient and doctor records.
 *
 * The rules under test: a profile is created once and returned again on a repeat call
 * instead of failing, the id always comes from the authenticated account and never from
 * the body, a licence number is validated and unique, the daily limit accepts only its
 * documented range and a change to it is audited at every clinic the doctor works at,
 * and one account never sees another's profile.
 */
final class ProfileApiTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_a_patient_profile_is_created_once_and_read_back(): void
    {
        $user = $this->makeUser();
        $this->authenticate($user);

        $this->getJson('/api/v1/me/patient')
            ->assertNotFound()
            ->assertJsonPath('reason', 'patient_profile_not_found');

        $created = $this->postJson('/api/v1/me/patient', [
            'display_name' => 'Mahmoud Ramadan',
            'phone' => '+201555614624',
            'locale' => 'ar',
        ]);

        $created->assertCreated();
        $id = (string) $created->json('patient.id');

        $again = $this->postJson('/api/v1/me/patient', ['display_name' => 'Another Name']);
        $again->assertOk();
        $again->assertJsonPath('patient.id', $id);

        $this->assertSame(1, DB::table('patients')->where('user_id', $user)->count());

        $this->getJson('/api/v1/me/patient')
            ->assertOk()
            ->assertJsonPath('patient.display_name', 'Mahmoud Ramadan')
            ->assertJsonPath('patient.phone', '+201555614624');
    }

    public function test_a_patient_profile_requires_a_display_name(): void
    {
        $this->authenticate($this->makeUser());

        $this->postJson('/api/v1/me/patient', ['phone' => '+201555614624'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('display_name');
    }

    public function test_a_doctor_profile_is_created_validated_and_read_back(): void
    {
        $user = $this->makeUser();
        $this->authenticate($user);

        $this->getJson('/api/v1/me/doctor')->assertNotFound();

        $created = $this->postJson('/api/v1/me/doctor', [
            'license_number' => '1234567',
            'license_authority' => 'Egyptian Medical Syndicate',
            'daily_appointment_limit' => 12,
        ]);

        $created->assertCreated();
        $created->assertJsonPath('doctor.verification_status', 'verified');

        $this->getJson('/api/v1/me/doctor')
            ->assertOk()
            ->assertJsonPath('doctor.license_number', '1234567')
            ->assertJsonPath('doctor.daily_appointment_limit', 12);

        $again = $this->postJson('/api/v1/me/doctor', ['license_number' => '7654321']);
        $again->assertOk();
        $this->assertSame(1, DB::table('doctor_profiles')->where('user_id', $user)->count());
    }

    public function test_a_licence_number_must_be_digits_and_unique(): void
    {
        $this->makeDoctorProfile();
        $taken = (string) DB::table('doctor_profiles')->value('license_number');

        $this->authenticate($this->makeUser());

        $this->postJson('/api/v1/me/doctor', ['license_number' => 'ABC-123'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('license_number');

        $this->postJson('/api/v1/me/doctor', ['license_number' => $taken])
            ->assertStatus(422)
            ->assertJsonValidationErrors('license_number');
    }

    public function test_the_daily_limit_is_updated_within_its_range(): void
    {
        $user = $this->makeUser();
        $doctor = $this->makeDoctorProfile($user);
        $this->authenticate($user);

        $this->patchJson('/api/v1/me/doctor', ['daily_appointment_limit' => 8])
            ->assertOk()
            ->assertJsonPath('doctor.daily_appointment_limit', 8);

        $this->patchJson('/api/v1/me/doctor', ['daily_appointment_limit' => null])
            ->assertOk()
            ->assertJsonPath('doctor.daily_appointment_limit', null);

        $this->patchJson('/api/v1/me/doctor', ['daily_appointment_limit' => 0])
            ->assertStatus(422)
            ->assertJsonValidationErrors('daily_appointment_limit');

        $this->patchJson('/api/v1/me/doctor', ['daily_appointment_limit' => 201])
            ->assertStatus(422)
            ->assertJsonValidationErrors('daily_appointment_limit');

        $this->assertNull(DB::table('doctor_profiles')->where('id', $doctor)->value('daily_appointment_limit'));
    }

    public function test_changing_the_daily_limit_is_recorded_at_each_clinic_the_doctor_works_at(): void
    {
        $user = $this->makeUser();
        $this->makeDoctorProfile($user);
        $provider = $this->makeProvider();
        $membership = $this->makeMembership($provider, $user);

        DB::table('provider_role_assignments')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $provider,
            'membership_id' => $membership,
            'role' => 'doctor',
            'status' => 'active',
            'starts_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->authenticate($user);

        $this->patchJson('/api/v1/me/doctor', ['daily_appointment_limit' => 6])->assertOk();

        $row = (array) DB::table('provider_audit_log')
            ->where('provider_id', $provider)
            ->where('action', 'doctor.daily_limit_changed')
            ->first();

        $this->assertNotEmpty($row);
        $this->assertSame($user, (string) $row['actor_user_id']);
        $this->assertSame(['daily_appointment_limit' => 6], json_decode((string) $row['after_state'], true));
    }

    public function test_one_account_never_sees_another_profile(): void
    {
        $this->authenticate($this->makeUser());
        $this->postJson('/api/v1/me/patient', ['display_name' => 'Owner'])->assertCreated();

        $this->authenticate($this->makeUser());

        $this->getJson('/api/v1/me/patient')->assertNotFound();
        $this->getJson('/api/v1/me/doctor')->assertNotFound();
    }

    public function test_the_profile_routes_require_a_token(): void
    {
        $this->getJson('/api/v1/me/patient')->assertUnauthorized();
        $this->postJson('/api/v1/me/patient', ['display_name' => 'X'])->assertUnauthorized();
        $this->getJson('/api/v1/me/doctor')->assertUnauthorized();
        $this->postJson('/api/v1/me/doctor', ['license_number' => '1234567'])->assertUnauthorized();
        $this->patchJson('/api/v1/me/doctor', ['daily_appointment_limit' => 5])->assertUnauthorized();
    }

    private function authenticate(string $userId): void
    {
        $user = User::query()->findOrFail($userId);

        $this->app['auth']->forgetGuards();

        $this->withToken((string) $user->createToken('profile-api-test')->plainTextToken);
    }
}
