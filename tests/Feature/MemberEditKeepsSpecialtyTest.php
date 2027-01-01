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
 * Editing a member changes what the edit names, and nothing else.
 *
 * The team screen saves a member's post, grants and phone; the doctors screen saves the
 * speciality. Each used to write the other's fields: the affiliation was rewritten on every
 * save with the speciality read from a request that never carried it, so saving a member
 * erased the speciality the patient's app shows.
 */
final class MemberEditKeepsSpecialtyTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_saving_a_member_without_a_speciality_keeps_the_one_they_have(): void
    {
        $provider = $this->makeProvider();
        $supervisor = $this->supervisorFor($provider);

        $doctorUser = $this->makeUser();
        $membership = $this->makeMembership($provider, $doctorUser);
        $doctor = $this->makeDoctorProfile($doctorUser);
        $specialty = $this->specialty($provider);

        DB::table('doctor_affiliations')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $provider,
            'doctor_profile_id' => $doctor,
            'branch_id' => null,
            'specialty_id' => $specialty,
            'status' => 'active',
            'verification_status' => 'verified',
            'starts_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->authenticate($supervisor);

        // The team screen's own save: the post and the grants, no speciality.
        $this->patchJson("/api/v1/providers/{$provider}/members/{$membership}", [
            'role' => 'doctor',
            'post' => 'doctor',
            'capabilities' => ['clinical'],
        ])->assertOk();

        $this->assertSame(
            $specialty,
            (string) DB::table('doctor_affiliations')->where('doctor_profile_id', $doctor)->value('specialty_id'),
        );
    }

    public function test_a_member_moved_back_to_a_place_they_worked_before_is_saved_not_refused(): void
    {
        $provider = $this->makeProvider();
        $supervisor = $this->supervisorFor($provider);
        $branch = $this->makeBranch($provider, 'MASALLA');

        $member = $this->makeUser();
        $membership = $this->makeMembership($provider, $member);

        // A member with a grant to move: the save re-scopes what he holds, so there has to
        // be something to re-scope.
        DB::table('provider_role_assignments')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $provider,
            'membership_id' => $membership,
            'role' => 'booking_employee',
            'branch_id' => $branch,
            'status' => 'active',
            'starts_at' => now(),
            'created_at' => now(),
        ]);

        $this->authenticate($supervisor);

        // One branch, then the whole centre, then that branch again: the second grant at
        // the same scope used to collide with the row revoked a moment earlier.
        $this->putJson("/api/v1/providers/{$provider}/members/{$membership}/branches", ['branch_ids' => [$branch]])
            ->assertOk();
        $this->putJson("/api/v1/providers/{$provider}/members/{$membership}/branches", ['branch_ids' => []])
            ->assertOk();
        $this->putJson("/api/v1/providers/{$provider}/members/{$membership}/branches", ['branch_ids' => [$branch]])
            ->assertOk();

        $active = DB::table('provider_role_assignments')
            ->where('membership_id', $membership)
            ->where('status', 'active')
            ->whereNull('revoked_at')
            ->pluck('branch_id')
            ->all();

        $this->assertSame([$branch], $active);
    }

    private function specialty(string $providerId): string
    {
        $id = (string) Str::uuid();

        DB::table('specialties')->insert([
            'id' => $id,
            'provider_id' => $providerId,
            'name' => 'أسنان الأطفال',
            'sort_order' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $id;
    }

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
        ]);

        return $userId;
    }

    private function authenticate(string $userId): void
    {
        $user = User::query()->findOrFail($userId);

        $this->app['auth']->forgetGuards();

        $this->withToken((string) $user->createToken('member-edit-test')->plainTextToken);
    }
}
