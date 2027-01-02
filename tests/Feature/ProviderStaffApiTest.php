<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * Staff management and self-service onboarding.
 *
 * The rules under test are the ones the authorization matrix states as
 * non-negotiable: staff assignments are the supervisor's alone, nobody grants
 * themselves anything, a suspended member is denied on the very next request, and
 * a provider never loses its last supervisor.
 */
final class ProviderStaffApiTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_onboarding_makes_the_first_member_a_supervisor(): void
    {
        $founder = $this->makeUser();
        $this->authenticate($founder);

        $response = $this->postJson('/api/v1/providers', [
            'provider_type' => 'clinic',
            'legal_name' => 'New Clinic LLC',
            'display_name' => 'New Clinic',
            'country_code' => 'eg',
            'default_currency' => 'egp',
        ]);

        $response->assertCreated();
        $response->assertJsonPath('provider.status', 'active');
        $response->assertJsonPath('membership.role', 'provider_supervisor');

        $providerId = (string) $response->json('provider.id');

        $this->assertSame('EG', DB::table('providers')->where('id', $providerId)->value('country_code'));

        // The founder can manage the provider immediately, and is its only member.
        $members = $this->getJson('/api/v1/providers/'.$providerId.'/members');
        $members->assertOk();
        $members->assertJsonCount(1, 'data');
        $members->assertJsonPath('data.0.user.id', $founder);
        $members->assertJsonPath('data.0.roles', ['provider_supervisor']);
        $members->assertJsonPath('data.0.status', 'active');

        // A centre that is open is a centre patients can find: nothing sits between a new
        // installation and its first booking.
        $this->getJson('/api/v1/marketplace/providers')
            ->assertOk()
            ->assertJsonFragment(['id' => $providerId]);
    }

    public function test_the_staff_routes_are_rate_limited(): void
    {
        $provider = $this->makeProvider();
        $this->authenticate($this->supervisorFor($provider));

        // Adding a member answers whether an address has an account (P23-08), so the
        // endpoint is bounded: the count is the interim limit until invitations exist.
        for ($attempt = 0; $attempt < 30; $attempt++) {
            $this->getJson('/api/v1/providers/'.$provider.'/members')->assertOk();
        }

        $this->getJson('/api/v1/providers/'.$provider.'/members')->assertStatus(429);
    }

    public function test_adding_a_doctor_makes_them_affiliated_with_the_provider(): void
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $supervisor = $this->supervisorFor($provider);
        $doctorUser = $this->makeUser();
        $doctor = $this->makeDoctorProfile($doctorUser);
        $email = (string) DB::table('users')->where('id', $doctorUser)->value('email');

        $this->authenticate($supervisor);

        $this->postJson('/api/v1/providers/'.$provider.'/members', [
            'user_id' => $doctorUser,
            'email' => $email,
            'role' => 'doctor',
            'branch_id' => $branch,
        ])->assertCreated();

        $affiliation = (array) DB::table('doctor_affiliations')
            ->where('provider_id', $provider)
            ->where('doctor_profile_id', $doctor)
            ->first();

        $this->assertNotEmpty($affiliation);
        $this->assertSame('active', (string) $affiliation['status']);
        $this->assertSame($branch, (string) $affiliation['branch_id']);
    }

    public function test_a_member_made_a_doctor_is_affiliated_so_the_catalogue_can_sell_for_him(): void
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $service = $this->makeService($provider);
        $supervisor = $this->supervisorFor($provider);
        $employee = $this->makeUser();
        $email = (string) DB::table('users')->where('id', $employee)->value('email');

        $this->authenticate($supervisor);

        $created = $this->postJson('/api/v1/providers/'.$provider.'/members', [
            'user_id' => $employee,
            'email' => $email,
            'role' => 'booking_employee',
        ])->assertCreated();

        $membershipId = (string) $created->json('membership_id');

        // He was hired for the desk, and the centre then makes him one of its doctors.
        // Before this, the affiliation was only ever written when the member was first
        // added, so a doctor who arrived this way could never be given a service.
        $this->patchJson('/api/v1/providers/'.$provider.'/members/'.$membershipId, [
            'role' => 'doctor',
        ])->assertOk();

        $profileId = DB::table('doctor_profiles')->where('user_id', $employee)->value('id');
        $this->assertIsString($profileId);

        $affiliation = DB::table('doctor_affiliations')
            ->where('provider_id', $provider)
            ->where('doctor_profile_id', $profileId)
            ->first();

        $this->assertNotNull($affiliation, 'a doctor in the team must be affiliated, or nothing can be sold for him');
        $this->assertSame('active', (string) $affiliation->status);

        // And the catalogue accepts him: the offering is created rather than refused
        // with doctor_not_affiliated.
        $this->postJson('/api/v1/providers/'.$provider.'/offerings', [
            'branch_id' => $branch,
            'doctor_profile_id' => $profileId,
            'provider_service_id' => $service,
            'duration_minutes' => 30,
            'price_minor' => 25000,
        ])->assertCreated();
    }

    public function test_a_supervisor_adds_a_member_and_changes_their_role(): void
    {
        $provider = $this->makeProvider();
        $supervisor = $this->supervisorFor($provider);
        $employee = $this->makeUser();
        $email = (string) DB::table('users')->where('id', $employee)->value('email');

        $this->authenticate($supervisor);

        $created = $this->postJson('/api/v1/providers/'.$provider.'/members', [
            'user_id' => $employee,
            'email' => $email,
            'role' => 'booking_employee',
            'capabilities' => ['collection'],
        ]);

        $created->assertCreated();
        $created->assertJsonPath('user.id', $employee);
        $created->assertJsonPath('roles', ['booking_employee']);
        $created->assertJsonPath('capabilities', ['collection']);

        $membershipId = (string) $created->json('membership_id');

        $updated = $this->patchJson('/api/v1/providers/'.$provider.'/members/'.$membershipId, [
            'role' => 'doctor',
            'capabilities' => [],
        ]);

        $updated->assertOk();
        $updated->assertJsonPath('roles', ['doctor']);
        $updated->assertJsonPath('capabilities', []);

        // The old role is revoked, not duplicated: the member holds exactly one.
        $this->assertSame(1, DB::table('provider_role_assignments')
            ->where('membership_id', $membershipId)
            ->where('status', 'active')
            ->count());
    }

    public function test_a_manager_changes_a_members_number_and_the_old_one_stops_being_a_way_in(): void
    {
        $provider = $this->makeProvider();
        $supervisor = $this->supervisorFor($provider);
        $employee = $this->makeUser();
        $email = (string) DB::table('users')->where('id', $employee)->value('email');

        DB::table('users')->where('id', $employee)->update([
            'phone' => '+201000000001',
            'phone_verified_at' => now(),
        ]);

        $this->authenticate($supervisor);

        $created = $this->postJson('/api/v1/providers/'.$provider.'/members', [
            'user_id' => $employee,
            'email' => $email,
            'role' => 'booking_employee',
        ]);
        $created->assertCreated();
        $membershipId = (string) $created->json('membership_id');

        $updated = $this->patchJson('/api/v1/providers/'.$provider.'/members/'.$membershipId, [
            'phone' => '+201000000009',
        ]);

        $updated->assertOk();
        $updated->assertJsonPath('user.id', $employee);
        $updated->assertJsonPath('user.phone', '+201000000009');

        $this->assertSame(0, DB::table('users')->where('phone', '+201000000001')->count());
        $this->assertSame('+201000000009', (string) DB::table('users')->where('id', $employee)->value('phone'));
        $this->assertNull(DB::table('users')->where('id', $employee)->value('phone_verified_at'));
    }

    public function test_a_number_another_account_holds_is_refused_with_a_sentence(): void
    {
        $provider = $this->makeProvider();
        $supervisor = $this->supervisorFor($provider);
        $employee = $this->makeUser();
        $email = (string) DB::table('users')->where('id', $employee)->value('email');

        $other = $this->makeUser();
        DB::table('users')->where('id', $other)->update(['phone' => '+201000000002']);

        $this->authenticate($supervisor);

        $created = $this->postJson('/api/v1/providers/'.$provider.'/members', [
            'user_id' => $employee,
            'email' => $email,
            'role' => 'booking_employee',
        ]);
        $created->assertCreated();
        $membershipId = (string) $created->json('membership_id');

        $refused = $this->patchJson('/api/v1/providers/'.$provider.'/members/'.$membershipId, [
            'phone' => '+201000000002',
        ]);

        $refused->assertStatus(409);
        $refused->assertJsonPath('reason', 'phone_taken');
        $this->assertNotSame('', (string) $refused->json('message'));
        $this->assertSame('+201000000002', (string) DB::table('users')->where('id', $other)->value('phone'));
    }

    public function test_suspending_a_member_puts_their_calls_back_in_the_queue(): void
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $doctor = $this->makeDoctorProfile($this->makeUser());
        $offering = $this->makeOffering($provider, $branch, $doctor, $this->makeService($provider));
        $patient = $this->makePatient();
        $visit = $this->makeAppointment($provider, $branch, $offering, $doctor, $patient, null, '2027-03-02 10:00:00');

        $supervisor = $this->supervisorFor($provider);
        $employee = $this->makeUser();
        $membershipId = $this->membershipWithRole($provider, $employee, 'booking_employee');

        // The employee holds the call: a patient nobody else will ring while they are out.
        DB::table('appointments')->where('id', $visit)->update([
            'confirmation_state' => 'booked',
            'confirmation_owner_user_id' => $employee,
        ]);

        $this->authenticate($supervisor);
        $this->postJson('/api/v1/providers/'.$provider.'/members/'.$membershipId.'/suspend')
            ->assertOk()
            ->assertJsonPath('status', 'suspended');

        // Back in the queue, still waiting for the call - and the release is on the record
        // with the person who was holding it.
        $this->assertNull(DB::table('appointments')->where('id', $visit)->value('confirmation_owner_user_id'));
        $this->assertSame('booked', (string) DB::table('appointments')->where('id', $visit)->value('confirmation_state'));
        $this->assertSame(
            1,
            DB::table('provider_audit_log')->where('action', 'appointment.claim.released_on_suspend')->where('entity_id', $visit)->count(),
        );
    }

    public function test_suspending_a_member_denies_the_next_request(): void
    {
        $provider = $this->makeProvider();
        $supervisor = $this->supervisorFor($provider);
        $employee = $this->makeUser();
        $membershipId = $this->membershipWithRole($provider, $employee, 'booking_employee');
        $this->makeCapabilityGrant($provider, $membershipId, 'operations');

        $this->authenticate($employee);
        $this->getJson('/api/v1/providers/'.$provider.'/appointments')->assertOk();

        $this->authenticate($supervisor);
        $this->postJson('/api/v1/providers/'.$provider.'/members/'.$membershipId.'/suspend')
            ->assertOk()
            ->assertJsonPath('status', 'suspended');

        // Same token, no expiry waited for: the membership status is the check.
        $this->authenticate($employee);
        $this->getJson('/api/v1/providers/'.$provider.'/appointments')->assertForbidden();

        $this->authenticate($supervisor);
        $this->postJson('/api/v1/providers/'.$provider.'/members/'.$membershipId.'/activate')
            ->assertOk()
            ->assertJsonPath('status', 'active');

        $this->authenticate($employee);
        $this->getJson('/api/v1/providers/'.$provider.'/appointments')->assertOk();
    }

    public function test_activating_a_doctor_puts_his_offerings_back_on_sale(): void
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $doctorUser = $this->makeUser();
        $doctor = $this->makeDoctorProfile($doctorUser);
        $offering = $this->makeOffering($provider, $branch, $doctor, $this->makeService($provider));
        $membershipId = $this->membershipWithRole($provider, $doctorUser, 'doctor');

        $supervisor = $this->supervisorFor($provider);
        $this->authenticate($supervisor);

        $this->postJson('/api/v1/providers/'.$provider.'/members/'.$membershipId.'/suspend')
            ->assertOk()
            ->assertJsonPath('status', 'suspended');

        // Off the marketplace with the doctor: a suspended doctor takes no new bookings.
        $this->assertSame(
            'paused',
            (string) DB::table('doctor_service_branches')->where('id', $offering)->value('status'),
        );

        $this->postJson('/api/v1/providers/'.$provider.'/members/'.$membershipId.'/activate')
            ->assertOk()
            ->assertJsonPath('status', 'active');

        // Back on sale with him: the app lists a doctor through what he is sold for.
        $this->assertSame(
            'active',
            (string) DB::table('doctor_service_branches')->where('id', $offering)->value('status'),
        );
    }

    public function test_activating_a_doctor_leaves_an_offering_he_paused_himself_paused(): void
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $doctorUser = $this->makeUser();
        $doctor = $this->makeDoctorProfile($doctorUser);
        $offering = $this->makeOffering($provider, $branch, $doctor, $this->makeService($provider));
        $membershipId = $this->membershipWithRole($provider, $doctorUser, 'doctor');

        // Paused by the doctor, long before anybody suspended him.
        DB::table('doctor_service_branches')->where('id', $offering)->update([
            'status' => 'paused',
            'updated_at' => now()->subMinutes(30),
        ]);

        $supervisor = $this->supervisorFor($provider);
        $this->authenticate($supervisor);

        $this->postJson('/api/v1/providers/'.$provider.'/members/'.$membershipId.'/suspend')->assertOk();
        $this->postJson('/api/v1/providers/'.$provider.'/members/'.$membershipId.'/activate')->assertOk();

        // His own decision is not undone by somebody else's suspension.
        $this->assertSame(
            'paused',
            (string) DB::table('doctor_service_branches')->where('id', $offering)->value('status'),
        );
    }

    public function test_removing_a_member_closes_the_door_and_keeps_their_work(): void
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $doctor = $this->makeDoctorProfile($this->makeUser());
        $offering = $this->makeOffering($provider, $branch, $doctor, $this->makeService($provider));
        $patient = $this->makePatient();
        $visit = $this->makeAppointment($provider, $branch, $offering, $doctor, $patient, null, '2027-03-03 10:00:00');

        $supervisor = $this->supervisorFor($provider);
        $employee = $this->makeUser();
        $membershipId = $this->membershipWithRole($provider, $employee, 'booking_employee');
        $this->makeCapabilityGrant($provider, $membershipId, 'operations');

        DB::table('appointments')->where('id', $visit)->update([
            'confirmation_state' => 'booked',
            'confirmation_owner_user_id' => $employee,
        ]);

        // Before: on the team and in the centre.
        $this->authenticate($supervisor);
        $this->getJson('/api/v1/providers/'.$provider.'/members')
            ->assertOk()
            ->assertJsonFragment(['status' => 'active']);

        $this->authenticate($employee);
        $this->getJson('/api/v1/providers/'.$provider.'/appointments')->assertOk();

        $this->authenticate($supervisor);
        $this->deleteJson('/api/v1/providers/'.$provider.'/members/'.$membershipId)
            ->assertOk()
            ->assertJsonPath('status', 'revoked');

        // Off the team list, and the row is revoked rather than deleted.
        $list = $this->getJson('/api/v1/providers/'.$provider.'/members')->assertOk();
        $ids = array_column((array) $list->json('data'), 'membership_id');
        $this->assertNotContains($membershipId, $ids);
        $this->assertSame('revoked', (string) DB::table('provider_memberships')->where('id', $membershipId)->value('status'));

        // The door: the same token is refused on the very next request.
        $this->authenticate($employee);
        $this->getJson('/api/v1/providers/'.$provider.'/appointments')->assertForbidden();

        // The grants went with them.
        $this->assertSame(0, DB::table('provider_role_assignments')
            ->where('membership_id', $membershipId)->where('status', 'active')->count());
        $this->assertSame(0, DB::table('provider_capability_assignments')
            ->where('membership_id', $membershipId)->where('status', 'active')->count());

        // The calls came back to the queue, still محجوز, with the release on the record.
        $this->assertNull(DB::table('appointments')->where('id', $visit)->value('confirmation_owner_user_id'));
        $this->assertSame('booked', (string) DB::table('appointments')->where('id', $visit)->value('confirmation_state'));
        $this->assertSame(1, DB::table('provider_audit_log')
            ->where('action', 'appointment.claim.released_on_removal')->where('entity_id', $visit)->count());

        // And the work keeps their name: the account, the visit and the audit lines are
        // all still there. Nothing is erased.
        $this->assertSame(1, DB::table('users')->where('id', $employee)->count());
        $this->assertSame(1, DB::table('appointments')->where('id', $visit)->count());
        $this->assertGreaterThanOrEqual(1, DB::table('provider_audit_log')
            ->where('entity_id', $membershipId)->where('action', 'member.removed')->count());
    }

    public function test_the_last_supervisor_cannot_remove_themselves(): void
    {
        $provider = $this->makeProvider();
        $supervisor = $this->supervisorFor($provider);
        $membershipId = (string) DB::table('provider_memberships')
            ->where('provider_id', $provider)->where('user_id', $supervisor)->value('id');

        // The refusal the service already gives a role change: the centre never loses its
        // last supervisor, and the reason travels with the code.
        $this->authenticate($supervisor);
        $this->deleteJson('/api/v1/providers/'.$provider.'/members/'.$membershipId)
            ->assertStatus(409)
            ->assertJsonPath('reason', 'last_supervisor');

        $this->assertSame('active', (string) DB::table('provider_memberships')->where('id', $membershipId)->value('status'));
    }

    public function test_a_member_without_the_supervisor_role_cannot_manage_staff(): void
    {
        $provider = $this->makeProvider();
        $this->supervisorFor($provider);
        $employee = $this->makeUser();
        $this->membershipWithRole($provider, $employee, 'booking_employee');
        $newcomer = $this->makeUser();

        $this->authenticate($employee);

        $this->getJson('/api/v1/providers/'.$provider.'/members')->assertForbidden();

        $this->postJson('/api/v1/providers/'.$provider.'/members', [
            'user_id' => $newcomer,
            'role' => 'booking_employee',
        ])->assertForbidden();
    }

    public function test_a_supervisor_cannot_change_their_own_role(): void
    {
        $provider = $this->makeProvider();
        $supervisor = $this->supervisorFor($provider);
        $second = $this->supervisorFor($provider);

        $this->authenticate($supervisor);

        $ownMembership = (string) DB::table('provider_memberships')
            ->where('provider_id', $provider)
            ->where('user_id', $supervisor)
            ->value('id');

        // The manager may edit himself: he is the top of the product, and there is no
        // other manager to ask. What he may not do is take every capability off himself,
        // because the console would close behind him.
        $this->patchJson('/api/v1/providers/'.$provider.'/members/'.$ownMembership, [
            'capabilities' => ['finance'],
        ])->assertOk();

        $this->patchJson('/api/v1/providers/'.$provider.'/members/'.$ownMembership, [
            'capabilities' => [],
        ])->assertStatus(422)->assertJsonPath('reason', 'self_lockout');

        // And he still cannot hand himself a grant he does not hold.
        $this->patchJson('/api/v1/providers/'.$provider.'/members/'.$ownMembership, [
            'capabilities' => ['clinical'],
        ])->assertOk();

        $this->assertSame('active', DB::table('provider_memberships')->where('id', $ownMembership)->value('status'));
        $this->assertSame($second, (string) DB::table('provider_memberships')
            ->where('provider_id', $provider)->where('user_id', $second)->value('user_id'));
    }

    public function test_the_last_supervisor_cannot_be_removed(): void
    {
        $provider = $this->makeProvider();
        $supervisor = $this->supervisorFor($provider);
        $membershipId = (string) DB::table('provider_memberships')
            ->where('provider_id', $provider)
            ->where('user_id', $supervisor)
            ->value('id');

        $this->authenticate($supervisor);

        // The only supervisor cannot demote themselves: nobody would be left.
        $this->patchJson('/api/v1/providers/'.$provider.'/members/'.$membershipId, [
            'role' => 'booking_employee',
        ])->assertStatus(409)->assertJsonPath('reason', 'last_supervisor');

        $this->postJson('/api/v1/providers/'.$provider.'/members/'.$membershipId.'/suspend')
            ->assertStatus(409)
            ->assertJsonPath('reason', 'last_supervisor');

        // With a second supervisor in place, stepping down is allowed.
        $second = $this->makeUser();
        $this->postJson('/api/v1/providers/'.$provider.'/members', [
            'user_id' => $second,
            'role' => 'provider_supervisor',
        ])->assertCreated();

        $this->patchJson('/api/v1/providers/'.$provider.'/members/'.$membershipId, [
            'role' => 'booking_employee',
        ])->assertOk()->assertJsonPath('roles', ['booking_employee']);

        // The first one is no longer a supervisor, so staff routes close on them.
        $this->getJson('/api/v1/providers/'.$provider.'/members')->assertForbidden();

        // And the new sole supervisor is protected the same way.
        $secondMembership = (string) DB::table('provider_memberships')
            ->where('provider_id', $provider)
            ->where('user_id', $second)
            ->value('id');

        $this->authenticate($second);
        $this->postJson('/api/v1/providers/'.$provider.'/members/'.$secondMembership.'/suspend')
            ->assertStatus(409)
            ->assertJsonPath('reason', 'last_supervisor');
    }

    public function test_a_supervisor_cannot_reach_another_provider(): void
    {
        $own = $this->makeProvider();
        $other = $this->makeProvider();
        $supervisor = $this->supervisorFor($own);
        $otherMembership = $this->membershipWithRole($other, $supervisor, 'booking_employee');

        $this->authenticate($supervisor);

        $this->getJson('/api/v1/providers/'.$other.'/members')->assertForbidden();
        $this->postJson('/api/v1/providers/'.$other.'/members/'.$otherMembership.'/suspend')->assertForbidden();
    }

    public function test_an_unknown_email_is_rejected_and_a_duplicate_membership_is_a_conflict(): void
    {
        $provider = $this->makeProvider();
        $supervisor = $this->supervisorFor($provider);
        $existing = $this->makeUser();
        $existingEmail = (string) DB::table('users')->where('id', $existing)->value('email');

        $this->authenticate($supervisor);

        // An address nobody holds is not a member: creating one needs the name and the
        // temporary password that would create the account, and neither came with this
        // request. The refusal is the service's 404, not a validation rule that would
        // have answered whether the address has an account (P23-08).
        $this->postJson('/api/v1/providers/'.$provider.'/members', [
            'email' => 'nobody@example.test',
            'role' => 'doctor',
        ])->assertNotFound()->assertJsonPath('reason', 'user_not_found');

        $this->postJson('/api/v1/providers/'.$provider.'/members', [
            'user_id' => $existing,
            'email' => $existingEmail,
            'role' => 'doctor',
        ])->assertCreated();

        $this->postJson('/api/v1/providers/'.$provider.'/members', [
            'user_id' => $existing,
            'email' => $existingEmail,
            'role' => 'booking_employee',
        ])->assertStatus(409)->assertJsonPath('reason', 'membership_exists');
    }

    public function test_staff_routes_require_a_token(): void
    {
        $provider = $this->makeProvider();

        $this->getJson('/api/v1/providers/'.$provider.'/members')->assertUnauthorized();
        $this->postJson('/api/v1/providers', [])->assertUnauthorized();
    }

    public function test_the_staff_capability_delegates_people_management_but_not_authority(): void
    {
        $provider = $this->makeProvider();
        $supervisor = $this->supervisorFor($provider);
        $delegate = $this->makeUser();
        $this->membershipWithRole($provider, $delegate, 'booking_employee');

        $this->authenticate($supervisor);

        // The supervisor hands over people management, and nothing else.
        $delegateMembership = (string) DB::table('provider_memberships')
            ->where('provider_id', $provider)->where('user_id', $delegate)->value('id');

        $this->patchJson('/api/v1/providers/'.$provider.'/members/'.$delegateMembership, [
            'capabilities' => ['staff'],
        ])->assertOk()->assertJsonPath('capabilities', ['staff']);

        $newcomer = $this->makeUser();

        $this->authenticate($delegate);

        // Hiring and role changes are in scope.
        $added = $this->postJson('/api/v1/providers/'.$provider.'/members', [
            'user_id' => $newcomer,
            'role' => 'booking_employee',
        ]);
        $added->assertCreated();

        // Handing out the supervisor role or the staff capability is not.
        $this->patchJson('/api/v1/providers/'.$provider.'/members/'.(string) $added->json('membership_id'), [
            'role' => 'provider_supervisor',
        ])->assertForbidden()->assertJsonPath('reason', 'supervisor_required');

        $this->postJson('/api/v1/providers/'.$provider.'/members', [
            'user_id' => $this->makeUser(),
            'role' => 'doctor',
            'capabilities' => ['staff'],
        ])->assertForbidden()->assertJsonPath('reason', 'supervisor_required');

        // Nor can the delegate touch the administrator who delegated.
        $supervisorMembership = (string) DB::table('provider_memberships')
            ->where('provider_id', $provider)->where('user_id', $supervisor)->value('id');

        $this->postJson('/api/v1/providers/'.$provider.'/members/'.$supervisorMembership.'/suspend')
            ->assertForbidden()
            ->assertJsonPath('reason', 'supervisor_required');

        $this->assertSame('active', DB::table('provider_memberships')->where('id', $supervisorMembership)->value('status'));
    }

    public function test_an_accountant_is_hired_with_the_money_and_nothing_else(): void
    {
        $provider = $this->makeProvider();
        $this->authenticate($this->supervisorFor($provider));

        $this->postJson('/api/v1/providers/'.$provider.'/members', [
            'name' => 'Centre Accountant',
            'email' => 'accountant@clinic.test',
            'password' => 'Temporary!Passw0rd',
            'phone' => '+201000000009',
            'role' => 'accountant',
        ])
            ->assertCreated()
            ->assertJsonPath('roles', ['accountant']);

        $held = (array) $this->getJson('/api/v1/providers/'.$provider.'/members')->json('data.0.capabilities');
        sort($held);

        // Finance, the money itself, and the reports that read it - named, not implied:
        // a tick on a screen has to match what the API allows.
        $this->assertSame(['collection', 'finance', 'reports'], $held);
    }

    public function test_the_supervisor_sets_what_a_job_may_open_for_every_member_in_it(): void
    {
        $provider = $this->makeProvider();
        $this->authenticate($this->supervisorFor($provider));

        $reception = $this->membershipWithRole($provider, $this->makeUser(), 'booking_employee');
        $receptionTwo = $this->membershipWithRole($provider, $this->makeUser(), 'booking_employee');
        $doctor = $this->membershipWithRole($provider, $this->makeUser(), 'doctor');

        $this->putJson('/api/v1/providers/'.$provider.'/roles/reception/capabilities', [
            'capabilities' => ['operations'],
        ])
            ->assertOk()
            ->assertJsonPath('post', 'reception')
            ->assertJsonPath('role', 'booking_employee')
            ->assertJsonPath('updated', 2);

        foreach ([$reception, $receptionTwo] as $membership) {
            $this->assertSame(
                ['operations'],
                DB::table('provider_capability_assignments')
                    ->where('membership_id', $membership)
                    ->where('status', 'active')
                    ->pluck('capability')
                    ->all(),
            );
        }

        // The doctor's job was not touched by a change made to the desk's.
        $this->assertSame(0, DB::table('provider_capability_assignments')->where('membership_id', $doctor)->count());
    }

    public function test_the_desk_and_the_call_centre_are_two_jobs_with_their_own_sets(): void
    {
        $provider = $this->makeProvider();
        $this->authenticate($this->supervisorFor($provider));

        $desk = $this->membershipWithRole($provider, $this->makeUser(), 'booking_employee');
        $callCentreUser = $this->makeUser();
        $callCentre = $this->membershipWithRole($provider, $callCentreUser, 'booking_employee');
        DB::table('provider_memberships')->where('id', $callCentre)->update(['post' => 'call_center', 'job_title' => 'كول سنتر']);

        // The desk's set reaches the desk and nobody else.
        $this->putJson('/api/v1/providers/'.$provider.'/roles/reception/capabilities', [
            'capabilities' => ['operations', 'finance'],
        ])->assertOk()->assertJsonPath('updated', 1);

        $this->assertSame(
            ['finance', 'operations'],
            DB::table('provider_capability_assignments')
                ->where('membership_id', $desk)
                ->where('status', 'active')
                ->pluck('capability')
                ->sort()
                ->values()
                ->all(),
        );
        $this->assertSame(0, DB::table('provider_capability_assignments')->where('membership_id', $callCentre)->count());

        // And the call centre's own set is the one it takes.
        $this->putJson('/api/v1/providers/'.$provider.'/roles/call_center/capabilities', [
            'capabilities' => ['booking'],
        ])->assertOk()->assertJsonPath('updated', 1);

        $this->assertSame(
            ['booking'],
            DB::table('provider_capability_assignments')
                ->where('membership_id', $callCentre)
                ->where('status', 'active')
                ->pluck('capability')
                ->all(),
        );
        $this->assertSame(
            ['finance', 'operations'],
            DB::table('provider_capability_assignments')
                ->where('membership_id', $desk)
                ->where('status', 'active')
                ->pluck('capability')
                ->sort()
                ->values()
                ->all(),
        );

        // Both jobs are listed, each with its own answer.
        $roles = $this->getJson('/api/v1/providers/'.$provider.'/roles')->assertOk();
        $this->assertSame(['booking'], $roles->json('roles.call_center'));
        $this->assertSame(['finance', 'operations'], $roles->json('roles.reception'));
        $this->assertArrayHasKey('supervisor', (array) $roles->json('roles'));
        $this->assertArrayHasKey('doctor', (array) $roles->json('roles'));
        $this->assertArrayHasKey('accountant', (array) $roles->json('roles'));
    }

    public function test_a_hire_takes_the_set_of_the_post_they_were_hired_into(): void
    {
        $provider = $this->makeProvider();
        $this->authenticate($this->supervisorFor($provider));

        $desk = $this->postJson('/api/v1/providers/'.$provider.'/members', [
            'name' => 'Desk One',
            'email' => 'desk.one@clinic.test',
            'password' => 'Temporary!Passw0rd',
            'phone' => '+201000000031',
            'role' => 'booking_employee',
            'preset' => 'reception',
        ])->assertCreated();

        $this->assertSame('reception', $desk->json('post'));
        $this->assertSame('استقبال', $desk->json('job_title'));

        $call = $this->postJson('/api/v1/providers/'.$provider.'/members', [
            'name' => 'Call One',
            'email' => 'call.one@clinic.test',
            'password' => 'Temporary!Passw0rd',
            'phone' => '+201000000032',
            'role' => 'booking_employee',
            'preset' => 'call_center',
        ])->assertCreated();

        $this->assertSame('call_center', $call->json('post'));
        $this->assertSame('كول سنتر', $call->json('job_title'));

        // Each holds the grants of the post, not of the role they share: the phone line
        // books and takes the calls, the desk books, works the day and collects. Sorted,
        // because the order the grants come back in is the database's, not the post's.
        $callHeld = array_values((array) $call->json('capabilities'));
        sort($callHeld);

        $this->assertSame(['booking', 'calls'], $callHeld);
        $deskHeld = array_values((array) $desk->json('capabilities'));
        sort($deskHeld);

        // The desk books, works the day and takes the money; finance is not the desk's.
        $this->assertSame(['booking', 'collection', 'operations'], $deskHeld);
    }

    public function test_a_doctor_hired_without_a_licence_is_hired_and_not_yet_working(): void
    {
        $provider = $this->makeProvider();
        $this->authenticate($this->supervisorFor($provider));

        // Hired before the syndicate's paperwork arrives: the hire must succeed, and the
        // answer must say the doctor exists but cannot take a visit yet.
        $waiting = $this->postJson('/api/v1/providers/'.$provider.'/members', [
            'name' => 'Dr Waiting',
            'email' => 'waiting.doctor@clinic.test',
            'password' => 'Temporary!Passw0rd',
            'role' => 'doctor',
            'preset' => 'doctor',
        ])->assertCreated();

        $this->assertNotNull($waiting->json('doctor_profile_id'), 'the doctor has no profile at all');
        $this->assertFalse((bool) $waiting->json('can_take_visits'));
        $needs = array_values((array) $waiting->json('needs'));
        sort($needs);
        $this->assertSame(['license', 'offering'], $needs);
        $this->assertNotSame('', (string) $waiting->json('readiness'));

        $profile = (string) DB::table('doctor_profiles')->where('id', (string) $waiting->json('doctor_profile_id'))->value('id');
        $this->assertSame('pending', (string) DB::table('doctor_profiles')->where('id', $profile)->value('verification_status'));

        // With the number, the only thing still owed is a service to be booked for.
        $licensed = $this->postJson('/api/v1/providers/'.$provider.'/members', [
            'name' => 'Dr Licensed',
            'email' => 'licensed.doctor@clinic.test',
            'password' => 'Temporary!Passw0rd',
            'role' => 'doctor',
            'preset' => 'doctor',
            'syndicate_number' => '44556677',
        ])->assertCreated();

        $this->assertSame(['offering'], array_values((array) $licensed->json('needs')));
        $this->assertFalse((bool) $licensed->json('can_take_visits'));
        $licensedProfile = (string) DB::table('doctor_profiles')->where('id', (string) $licensed->json('doctor_profile_id'))->value('id');
        $this->assertSame('verified', (string) DB::table('doctor_profiles')->where('id', $licensedProfile)->value('verification_status'));

        // The team list says the same thing about the same doctor, not only the hire answer.
        $team = $this->getJson('/api/v1/providers/'.$provider.'/members')->assertOk();
        $row = collect((array) $team->json('data'))
            ->first(fn ($member): bool => ($member['user']['email'] ?? '') === 'waiting.doctor@clinic.test');
        $this->assertNotNull($row, 'the doctor is not on the team list');
        $this->assertFalse((bool) $row['can_take_visits']);
    }

    public function test_the_supervisor_role_cannot_have_its_capabilities_rewritten(): void
    {
        $provider = $this->makeProvider();
        $this->authenticate($this->supervisorFor($provider));

        $this->putJson('/api/v1/providers/'.$provider.'/roles/supervisor/capabilities', [
            'capabilities' => [],
        ])
            ->assertStatus(422)
            ->assertJsonPath('reason', 'supervisor_holds_every_capability');
    }

    public function test_the_jobs_own_capabilities_are_what_a_new_member_takes(): void
    {
        $provider = $this->makeProvider();
        $this->authenticate($this->supervisorFor($provider));

        // The clinic says once what the desk may open, and then hires somebody into it.
        $this->putJson('/api/v1/providers/'.$provider.'/roles/reception/capabilities', [
            'capabilities' => ['operations'],
        ])->assertOk();

        $hired = $this->postJson('/api/v1/providers/'.$provider.'/members', [
            'name' => 'Reception One',
            'email' => 'reception.one@clinic.test',
            'password' => 'Temporary!Passw0rd',
            'phone' => '+201000000011',
            'role' => 'booking_employee',
        ])->assertCreated();

        $held = (array) $hired->json('capabilities');

        $this->assertSame(['operations'], array_values($held));
        $this->assertFalse((bool) $hired->json('capabilities_overridden'));

        $this->getJson('/api/v1/providers/'.$provider.'/roles')
            ->assertOk()
            ->assertJsonPath('roles.reception', ['operations']);
    }

    public function test_a_member_with_their_own_grants_is_not_moved_by_the_jobs_change(): void
    {
        $provider = $this->makeProvider();
        $this->authenticate($this->supervisorFor($provider));

        $reception = $this->postJson('/api/v1/providers/'.$provider.'/members', [
            'name' => 'Reception Two',
            'email' => 'reception.two@clinic.test',
            'password' => 'Temporary!Passw0rd',
            'phone' => '+201000000012',
            'role' => 'booking_employee',
            'capabilities' => ['operations', 'collection'],
        ])->assertCreated();

        $membership = (string) $reception->json('membership_id');

        $this->assertTrue((bool) $reception->json('capabilities_overridden'));

        // The job changes: the person who was given their own grants keeps them.
        $this->putJson('/api/v1/providers/'.$provider.'/roles/reception/capabilities', [
            'capabilities' => ['operations'],
        ])
            ->assertOk()
            ->assertJsonPath('updated', 0)
            ->assertJsonPath('overridden', 1);

        $held = DB::table('provider_capability_assignments')
            ->where('membership_id', $membership)
            ->where('status', 'active')
            ->pluck('capability')
            ->all();

        sort($held);

        $this->assertSame(['collection', 'operations'], $held);
    }

    public function test_changing_a_members_post_moves_their_grants_to_the_new_job(): void
    {
        $provider = $this->makeProvider();
        $supervisor = $this->supervisorFor($provider);
        $member = $this->membershipWithRole($provider, $this->makeUser(), 'booking_employee');
        DB::table('provider_memberships')->where('id', $member)->update(['post' => 'reception']);

        foreach (['booking', 'operations', 'collection'] as $capability) {
            $this->makeCapabilityGrant($provider, $member, $capability);
        }

        $this->authenticate($supervisor);

        // The post changes and no grants are named: the phone line's own set is what the
        // member takes. The desk's powers belong to the desk job, not to the person.
        $this->patchJson('/api/v1/providers/'.$provider.'/members/'.$member, ['post' => 'call_center'])->assertOk();

        $held = DB::table('provider_capability_assignments')
            ->where('membership_id', $member)->where('status', 'active')->pluck('capability')->all();
        sort($held);

        $this->assertSame(['booking', 'calls'], $held);

        // It is the job's set, not this person's own: a later change to the job reaches it.
        $this->assertSame('role_default', (string) DB::table('provider_capability_assignments')
            ->where('membership_id', $member)->where('capability', 'booking')->value('source'));

        // A request that names a list is a per-member set, and the post does not overrule it.
        $this->patchJson('/api/v1/providers/'.$provider.'/members/'.$member, [
            'post' => 'reception',
            'capabilities' => ['operations'],
        ])->assertOk();

        $held = DB::table('provider_capability_assignments')
            ->where('membership_id', $member)->where('status', 'active')->pluck('capability')->all();

        $this->assertSame(['operations'], $held);
    }

    public function test_saving_the_same_member_twice_does_not_copy_their_grants(): void
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $supervisor = $this->supervisorFor($provider);
        $doctor = $this->makeUser();
        $email = (string) DB::table('users')->where('id', $doctor)->value('email');

        $this->authenticate($supervisor);

        // Hired at a branch, so the hire writes its grants at that branch.
        $created = $this->postJson('/api/v1/providers/'.$provider.'/members', [
            'user_id' => $doctor,
            'email' => $email,
            'role' => 'doctor',
            'branch_id' => $branch,
            'capabilities' => ['clinical'],
        ])->assertCreated();

        $membershipId = (string) $created->json('membership_id');

        // The screen's own save: the same body, twice.
        $body = ['role' => 'doctor', 'post' => 'doctor', 'capabilities' => ['clinical']];

        $first = $this->patchJson('/api/v1/providers/'.$provider.'/members/'.$membershipId, $body)->assertOk();
        $second = $this->patchJson('/api/v1/providers/'.$provider.'/members/'.$membershipId, $body)->assertOk();

        // One role and one capability, not two of each: the save replaces the set.
        $this->assertSame(['doctor'], array_values((array) $second->json('roles')));
        $this->assertSame(['clinical'], array_values((array) $second->json('capabilities')));

        $this->assertSame(1, DB::table('provider_role_assignments')
            ->where('membership_id', $membershipId)->where('status', 'active')->count());
        $this->assertSame(1, DB::table('provider_capability_assignments')
            ->where('membership_id', $membershipId)->where('status', 'active')->count());

        // And the second save left the row exactly as the first one did.
        $this->assertEquals($first->json('roles'), $second->json('roles'));
        $this->assertEquals($first->json('capabilities'), $second->json('capabilities'));
    }

    public function test_the_centre_owner_may_grant_the_clinical_capability_he_does_not_hold(): void
    {
        $provider = $this->makeProvider();
        $supervisor = $this->supervisorFor($provider);
        $doctor = $this->membershipWithRole($provider, $this->makeUser(), 'doctor');

        $this->authenticate($supervisor);

        // The owner holds no capability grant at all: the supervisor role is the root of
        // trust in his own centre, so the clinical grant is his to hand out even though
        // he runs the desk and never practises.
        $this->assertSame(0, DB::table('provider_capability_assignments')
            ->where('provider_id', $provider)
            ->where('status', 'active')
            ->count());

        $saved = $this->patchJson('/api/v1/providers/'.$provider.'/members/'.$doctor, [
            'role' => 'doctor',
            'post' => 'doctor',
            'capabilities' => ['clinical', 'operations'],
        ]);

        $saved->assertOk();

        $held = DB::table('provider_capability_assignments')
            ->where('membership_id', $doctor)
            ->where('status', 'active')
            ->pluck('capability')
            ->all();

        sort($held);

        $this->assertSame(['clinical', 'operations'], $held);
    }

    public function test_a_delegate_cannot_grant_a_capability_they_do_not_hold(): void
    {
        $provider = $this->makeProvider();
        $supervisor = $this->supervisorFor($provider);
        $delegateUser = $this->makeUser();
        $delegate = $this->membershipWithRole($provider, $delegateUser, 'booking_employee');
        $other = $this->membershipWithRole($provider, $this->makeUser(), 'booking_employee');

        $this->authenticate($supervisor);

        // The supervisor hands over people management and the money, and nothing clinical.
        $this->patchJson('/api/v1/providers/'.$provider.'/members/'.$delegate, [
            'capabilities' => ['staff', 'collection'],
        ])->assertOk();

        $this->authenticate($delegateUser);

        $refused = $this->patchJson('/api/v1/providers/'.$provider.'/members/'.$other, [
            'capabilities' => ['clinical'],
        ]);

        $refused->assertForbidden()->assertJsonPath('reason', 'capability_not_held');
        $this->assertNotSame('', trim((string) $refused->json('message')));

        // The refused call wrote nothing.
        $this->assertSame(0, DB::table('provider_capability_assignments')
            ->where('membership_id', $other)
            ->where('capability', 'clinical')
            ->count());

        // The job's set is the same door: rewriting what the doctors may open would hand
        // every one of them the clinical grant the delegate could not give directly.
        $this->putJson('/api/v1/providers/'.$provider.'/roles/doctor/capabilities', [
            'capabilities' => ['clinical'],
        ])->assertForbidden()->assertJsonPath('reason', 'capability_not_held');

        $this->assertSame(0, DB::table('provider_role_capabilities')
            ->where('provider_id', $provider)
            ->where('capability', 'clinical')
            ->count());

        // What the delegate does hold is theirs to pass on.
        $this->patchJson('/api/v1/providers/'.$provider.'/members/'.$other, [
            'capabilities' => ['collection'],
        ])->assertOk();
    }

    private function supervisorFor(string $providerId): string
    {
        return $this->membershipWithRole($providerId, $this->makeUser(), 'provider_supervisor', true);
    }

    private function membershipWithRole(string $providerId, string $userId, string $role, bool $returnUser = false): string
    {
        $membershipId = $this->makeMembership($providerId, $userId);

        // The post the role means, as a hire writes it: the desk and the call centre
        // share a role, and the fixture's desk is the desk.
        DB::table('provider_memberships')->where('id', $membershipId)->update([
            'post' => match ($role) {
                'provider_supervisor' => 'supervisor',
                'doctor' => 'doctor',
                'accountant' => 'accountant',
                default => 'reception',
            },
        ]);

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

        return $returnUser ? $userId : $membershipId;
    }

    private function authenticate(string $userId): void
    {
        $user = User::query()->findOrFail($userId);

        // The request guard caches the user it resolved, so switching accounts
        // inside one test needs the guards forgotten first.
        $this->app['auth']->forgetGuards();

        $this->withToken((string) $user->createToken('provider-staff-api-test')->plainTextToken);
    }

    public function test_a_supervisor_resets_a_members_password_and_holds_the_account_to_the_change_screen(): void
    {
        $provider = $this->makeProvider();
        $member = $this->makeUser();
        $membershipId = $this->makeMembership($provider, $member);

        $this->authenticate($this->supervisorFor($provider));

        $response = $this->postJson('/api/v1/providers/'.$provider.'/members/'.$membershipId.'/reset-password');

        $response->assertOk();
        $response->assertJsonPath('data.membership_id', $membershipId);

        $temporary = (string) $response->json('temporary_password');

        $this->assertGreaterThanOrEqual(12, strlen($temporary));
        $this->assertTrue(Hash::check($temporary, (string) DB::table('users')->where('id', $member)->value('password')));
        $this->assertSame(1, (int) DB::table('users')->where('id', $member)->value('password_change_required'));
        $this->assertSame(1, DB::table('provider_audit_log')->where('action', 'member.password_reset')->count());
    }

    public function test_a_plain_member_cannot_reset_a_password(): void
    {
        $provider = $this->makeProvider();
        $member = $this->makeUser();
        $membershipId = $this->makeMembership($provider, $member);

        $this->authenticate($member);

        $this->postJson('/api/v1/providers/'.$provider.'/members/'.$membershipId.'/reset-password')
            ->assertForbidden();

        $this->assertSame(0, DB::table('provider_audit_log')->where('action', 'member.password_reset')->count());
    }
}
