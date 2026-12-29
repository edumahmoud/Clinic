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
 * A doctor the platform has not verified yet, vouched for by the centre that hired them.
 *
 * Until the profile and the affiliation both read `verified`, the patient-facing catalogue
 * drops the doctor: the offering carries no speciality, and the desk's booking wizard finds
 * nobody under that speciality at that branch. Verifying is the manager's own act, and an
 * edit to a doctor who is already verified must not quietly take that back.
 */
final class ProviderDoctorVerificationTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_the_manager_verifies_a_pending_doctor_and_the_wizard_can_place_him(): void
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $service = $this->makeService($provider);
        $supervisor = $this->supervisorFor($provider);

        $doctorUser = $this->makeUser();
        $doctor = $this->makeDoctorProfile($doctorUser);
        DB::table('doctor_profiles')->where('id', $doctor)->update([
            'verification_status' => 'pending',
            'verified_at' => null,
        ]);

        $affiliation = $this->makeAffiliation($provider, $doctor, $branch);

        $specialty = (string) Str::uuid();
        DB::table('specialties')->insert([
            'id' => $specialty,
            'provider_id' => $provider,
            'name' => 'تقويم الأسنان',
            'sort_order' => 0,
            'is_active' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('doctor_affiliations')->where('id', $affiliation)->update([
            'verification_status' => 'pending',
            'specialty_id' => $specialty,
        ]);

        $this->makeOffering($provider, $branch, $doctor, $service);

        $this->authenticate($supervisor);

        // Before: the doctor is on a service, and still the catalogue names no speciality,
        // which is exactly what leaves the wizard with nobody to offer.
        $before = collect($this->getJson('/api/v1/marketplace/providers/'.$provider.'/offerings')->assertOk()->json('offerings'));
        $row = $before->firstWhere('doctor_profile_id', $doctor);
        $this->assertIsArray($row);
        $this->assertNull($row['doctor_specialty'] ?? null);

        $this->postJson('/api/v1/providers/'.$provider.'/doctors/'.$doctor.'/verify')
            ->assertOk()
            ->assertJson(['doctor_id' => $doctor, 'verification_status' => 'verified']);

        $this->assertSame('verified', (string) DB::table('doctor_profiles')->where('id', $doctor)->value('verification_status'));
        $this->assertSame('verified', (string) DB::table('doctor_affiliations')->where('id', $affiliation)->value('verification_status'));

        // After: the same offering now says which speciality he is filed under.
        $after = collect($this->getJson('/api/v1/marketplace/providers/'.$provider.'/offerings')->assertOk()->json('offerings'));
        $verified = $after->firstWhere('doctor_profile_id', $doctor);
        $this->assertIsArray($verified);
        $this->assertSame('تقويم الأسنان', $verified['doctor_specialty'] ?? null);

        // A second press changes nothing and is not recorded as a change.
        $this->postJson('/api/v1/providers/'.$provider.'/doctors/'.$doctor.'/verify')->assertOk();
        $this->assertSame(1, DB::table('provider_audit_log')->where('action', 'doctor.verified')->count());
    }

    public function test_editing_a_verified_doctor_does_not_take_the_affiliation_back_to_pending(): void
    {
        $provider = $this->makeProvider();
        $supervisor = $this->supervisorFor($provider);

        $doctorUser = $this->makeUser();
        $membership = $this->makeMembership($provider, $doctorUser);
        DB::table('provider_memberships')->where('id', $membership)->update(['post' => 'doctor']);

        $doctor = $this->makeDoctorProfile($doctorUser);
        // The profile is still waiting on its syndicate number; the centre has already
        // vouched for the doctor, and an edit is not a reason to withdraw that.
        DB::table('doctor_profiles')->where('id', $doctor)->update(['verification_status' => 'pending']);

        $affiliation = $this->makeAffiliation($provider, $doctor);

        $this->authenticate($supervisor);

        $this->patchJson('/api/v1/providers/'.$provider.'/members/'.$membership, [
            'role' => 'doctor',
        ])->assertOk();

        $this->assertSame(
            'verified',
            (string) DB::table('doctor_affiliations')->where('id', $affiliation)->value('verification_status'),
            'a verified affiliation must survive an edit to a doctor whose profile is still pending',
        );
    }

    public function test_a_member_who_is_not_the_manager_cannot_verify_a_doctor(): void
    {
        $provider = $this->makeProvider();
        $desk = $this->makeUser();
        $this->makeMembership($provider, $desk);

        $doctorUser = $this->makeUser();
        $doctor = $this->makeDoctorProfile($doctorUser);
        $affiliation = $this->makeAffiliation($provider, $doctor);
        DB::table('doctor_affiliations')->where('id', $affiliation)->update(['verification_status' => 'pending']);

        $this->authenticate($desk);

        $this->postJson('/api/v1/providers/'.$provider.'/doctors/'.$doctor.'/verify')->assertForbidden();

        $this->assertSame('pending', (string) DB::table('doctor_affiliations')->where('id', $affiliation)->value('verification_status'));
    }

    public function test_another_centres_doctor_is_not_this_centres_to_verify(): void
    {
        $provider = $this->makeProvider();
        $other = $this->makeProvider();
        $supervisor = $this->supervisorFor($provider);

        $doctorUser = $this->makeUser();
        $doctor = $this->makeDoctorProfile($doctorUser);
        $affiliation = $this->makeAffiliation($other, $doctor);
        DB::table('doctor_affiliations')->where('id', $affiliation)->update(['verification_status' => 'pending']);

        $this->authenticate($supervisor);

        $this->postJson('/api/v1/providers/'.$provider.'/doctors/'.$doctor.'/verify')->assertNotFound();

        $this->assertSame('pending', (string) DB::table('doctor_affiliations')->where('id', $affiliation)->value('verification_status'));
    }

    /** The supervisor whose token may vouch for a doctor. */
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

        $this->withToken((string) $user->createToken('doctor-verification-test')->plainTextToken);
    }
}
