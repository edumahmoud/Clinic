<?php

declare(strict_types=1);

namespace Tests\Feature\Web;

use App\Livewire\ClinicAdmin;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * The clinic's setup screen writes through ProviderCatalogue, the same service the API
 * uses, and opens only for someone the `provider_staff` gate admits.
 */
final class ClinicAdminTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_a_supervisor_adds_a_branch_and_a_service(): void
    {
        $provider = $this->makeProvider();
        $this->actingAs(User::query()->findOrFail($this->supervisorFor($provider)));

        Livewire::test(ClinicAdmin::class, ['provider' => $provider])
            ->set('branchCode', 'giza')
            ->set('branchName', 'Giza branch')
            ->set('branchCity', 'Giza')
            ->call('addBranch')
            ->assertSee(__('app.admin.branch_added'))
            ->set('serviceCode', 'followup')
            ->set('serviceNameAr', 'متابعة')
            ->set('serviceNameEn', 'Follow-up')
            ->set('serviceDuration', 20)
            ->call('addService')
            ->assertSee(__('app.admin.service_added'));

        $branch = (array) DB::table('branches')->where('provider_id', $provider)->where('code', 'GIZA')->first();
        $service = (array) DB::table('provider_services')->where('provider_id', $provider)->where('service_code', 'FOLLOWUP')->first();

        $this->assertNotEmpty($branch);
        $this->assertSame('Giza branch', (string) $branch['name']);
        $this->assertSame(20, (int) $service['default_duration_minutes']);
        $this->assertSame('متابعة', (string) $service['name_ar']);
    }

    public function test_a_plain_member_cannot_open_the_setup_screen(): void
    {
        $provider = $this->makeProvider();
        $member = $this->makeUser();
        $this->makeMembership($provider, $member);
        $this->actingAs(User::query()->findOrFail($member));

        // The old admin URL sends the person to the people page, and the page itself is
        // the gate's decision: a plain member is refused there.
        $this->get('/app/admin/'.$provider)->assertRedirect('/app/team');
        $this->get('/app/team')->assertForbidden();
    }

    public function test_a_duplicate_branch_code_is_refused_without_a_second_row(): void
    {
        $provider = $this->makeProvider();
        $this->actingAs(User::query()->findOrFail($this->supervisorFor($provider)));

        $screen = Livewire::test(ClinicAdmin::class, ['provider' => $provider])
            ->set('branchCode', 'main')
            ->set('branchName', 'Main branch')
            ->call('addBranch')
            ->set('branchCode', 'main')
            ->set('branchName', 'Main branch again')
            ->call('addBranch')
            ->assertSee(__('app.admin.duplicate'));

        $this->assertSame(1, DB::table('branches')->where('provider_id', $provider)->count());
    }

    public function test_the_administration_creates_the_account_with_a_temporary_password(): void
    {
        $provider = $this->makeProvider();
        $this->actingAs(User::query()->findOrFail($this->supervisorFor($provider)));

        Livewire::test(ClinicAdmin::class, ['provider' => $provider])
            ->set('memberName', 'Reception One')
            ->set('memberEmail', 'reception.one@clinic.test')
            ->set('memberPassword', 'Temporary!Pass123')
            ->set('memberRole', 'booking_employee')
            ->call('addMember')
            ->assertSee(__('app.admin.member_added'));

        $member = User::query()->where('email', 'reception.one@clinic.test')->first();

        $this->assertNotNull($member);
        $this->assertSame('Reception One', $member->name);
        $this->assertTrue((bool) $member->password_change_required);
        $this->assertTrue(Hash::check('Temporary!Pass123', (string) $member->password));

        $membershipId = DB::table('provider_memberships')
            ->where('provider_id', $provider)
            ->where('user_id', (string) $member->id)
            ->value('id');

        $this->assertIsString($membershipId);
        $this->assertSame(
            'booking_employee',
            (string) DB::table('provider_role_assignments')
                ->where('membership_id', $membershipId)
                ->where('status', 'active')
                ->value('role'),
        );
    }

    public function test_an_address_that_already_has_an_account_stops_the_hire(): void
    {
        $provider = $this->makeProvider();
        $this->actingAs(User::query()->findOrFail($this->supervisorFor($provider)));

        $existing = $this->makeUser();
        $email = (string) DB::table('users')->where('id', $existing)->value('email');
        $before = (array) DB::table('users')->where('id', $existing)->first();

        Livewire::test(ClinicAdmin::class, ['provider' => $provider])
            ->set('memberName', 'Somebody Else')
            ->set('memberEmail', $email)
            ->set('memberPassword', 'Temporary!Pass123')
            ->set('memberRole', 'booking_employee')
            ->call('addMember')
            ->assertSee(__('app.admin.member_refusals.email_taken'));

        // Nothing was attached and nothing was overwritten.
        $this->assertSame(0, DB::table('provider_memberships')
            ->where('provider_id', $provider)
            ->where('user_id', $existing)
            ->count());
        $this->assertSame($before, (array) DB::table('users')->where('id', $existing)->first());
    }

    public function test_a_doctor_arrives_with_a_syndicate_number_and_gets_a_profile(): void
    {
        $provider = $this->makeProvider();
        $this->actingAs(User::query()->findOrFail($this->supervisorFor($provider)));

        Livewire::test(ClinicAdmin::class, ['provider' => $provider])
            ->set('memberName', 'Doctor One')
            ->set('memberEmail', 'doctor.one@clinic.test')
            ->set('memberPassword', 'Temporary!Pass123')
            ->set('memberRole', 'doctor')
            ->set('memberLicense', '123456')
            ->call('addMember')
            ->assertSee(__('app.admin.member_added'));

        $userId = (string) DB::table('users')->where('email', 'doctor.one@clinic.test')->value('id');

        $this->assertSame(
            '123456',
            (string) DB::table('doctor_profiles')->where('user_id', $userId)->value('license_number'),
        );
    }

    public function test_a_syndicate_number_already_held_is_refused(): void
    {
        $provider = $this->makeProvider();
        $this->actingAs(User::query()->findOrFail($this->supervisorFor($provider)));

        Livewire::test(ClinicAdmin::class, ['provider' => $provider])
            ->set('memberName', 'Doctor One')
            ->set('memberEmail', 'doctor.one@clinic.test')
            ->set('memberPassword', 'Temporary!Pass123')
            ->set('memberRole', 'doctor')
            ->set('memberLicense', '123456')
            ->call('addMember');

        Livewire::test(ClinicAdmin::class, ['provider' => $provider])
            ->set('memberName', 'Doctor Two')
            ->set('memberEmail', 'doctor.two@clinic.test')
            ->set('memberPassword', 'Temporary!Pass123')
            ->set('memberRole', 'doctor')
            ->set('memberLicense', '123456')
            ->call('addMember')
            ->assertSee(__('app.admin.member_refusals.license_taken'));

        $this->assertSame(0, DB::table('users')->where('email', 'doctor.two@clinic.test')->count());
    }

    public function test_the_created_account_is_recorded_in_the_audit_trail(): void
    {
        $provider = $this->makeProvider();
        $supervisor = $this->supervisorFor($provider);
        $this->actingAs(User::query()->findOrFail($supervisor));

        Livewire::test(ClinicAdmin::class, ['provider' => $provider])
            ->set('memberName', 'Reception Two')
            ->set('memberEmail', 'reception.two@clinic.test')
            ->set('memberPassword', 'Temporary!Pass123')
            ->set('memberRole', 'booking_employee')
            ->call('addMember');

        $userId = (string) DB::table('users')->where('email', 'reception.two@clinic.test')->value('id');
        $row = (array) DB::table('provider_audit_log')
            ->where('provider_id', $provider)
            ->where('action', 'member.added')
            ->latest('occurred_at')
            ->first();

        $this->assertNotEmpty($row);
        $this->assertSame($supervisor, (string) $row['actor_user_id']);
        $this->assertSame('provider_membership', (string) $row['entity_type']);
        $this->assertStringContainsString($userId, (string) $row['after_state']);
    }

    public function test_an_address_with_no_account_is_refused_when_no_password_is_typed(): void
    {
        $provider = $this->makeProvider();
        $this->actingAs(User::query()->findOrFail($this->supervisorFor($provider)));

        Livewire::test(ClinicAdmin::class, ['provider' => $provider])
            ->set('memberName', 'Nobody')
            ->set('memberEmail', 'nobody@example.test')
            ->set('memberRole', 'booking_employee')
            ->call('addMember')
            ->assertHasErrors(['memberPassword']);

        $this->assertSame(0, DB::table('users')->where('email', 'nobody@example.test')->count());
    }

    public function test_the_licence_field_is_a_doctors_field_and_empties_when_the_role_changes(): void
    {
        $provider = $this->makeProvider();
        $this->actingAs(User::query()->findOrFail($this->supervisorFor($provider)));

        Livewire::test(ClinicAdmin::class, ['provider' => $provider])
            // A doctor is asked for the licence the clinic registers them under.
            ->set('memberRole', 'doctor')
            ->assertSee('id="memberLicense"', false)
            ->set('memberLicense', '123456')
            ->assertSet('memberLicense', '123456')
            // A receptionist is not: the field goes, and the number typed for the
            // doctor does not travel with the role.
            ->set('memberRole', 'booking_employee')
            ->assertDontSee('id="memberLicense"', false)
            ->assertSet('memberLicense', '');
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
            'updated_at' => now(),
        ]);

        return $userId;
    }

    public function test_the_manager_resets_a_members_password_and_sees_it_once(): void
    {
        $provider = $this->makeProvider();
        $member = $this->makeUser();
        $membershipId = $this->makeMembership($provider, $member);
        $this->actingAs(User::query()->findOrFail($this->supervisorFor($provider)));

        $screen = Livewire::test(ClinicAdmin::class, ['provider' => $provider])
            ->call('resetMemberPassword', $membershipId)
            ->assertSet('refusal', null)
            ->assertSet('notice', __('app.admin.password_reset'));

        /** @var array{password: string} $resetFor */
        $resetFor = $screen->get('resetFor');
        $temporary = (string) $resetFor['password'];

        $this->assertGreaterThanOrEqual(12, strlen($temporary));
        $this->assertTrue(Hash::check($temporary, (string) DB::table('users')->where('id', $member)->value('password')));
        $this->assertSame(1, (int) DB::table('users')->where('id', $member)->value('password_change_required'));
        $this->assertSame(
            'member.password_reset',
            (string) DB::table('provider_audit_log')->where('entity_id', $membershipId)->value('action')
        );

        // Nothing on the server holds the plain password: the panel is the only copy.
        $screen->call('dismissReset')->assertSet('resetFor', null);
    }

    public function test_the_manager_corrects_a_members_name_address_and_syndicate_number(): void
    {
        $provider = $this->makeProvider();
        $doctor = $this->makeUser();
        $membershipId = $this->makeMembership($provider, $doctor);
        $this->makeDoctorProfile($doctor);
        $this->actingAs(User::query()->findOrFail($this->supervisorFor($provider)));

        Livewire::test(ClinicAdmin::class, ['provider' => $provider])
            ->call('startEdit', $membershipId)
            ->set('editName', 'Doctor Corrected')
            ->set('editEmail', 'doctor.corrected@clinic.test')
            ->set('editLicense', '7654321')
            ->call('saveEdit')
            ->assertSet('refusal', null)
            ->assertSet('editing', null)
            ->assertSee(__('app.admin.member_saved'));

        $row = (array) DB::table('users')->where('id', $doctor)->first();

        $this->assertSame('Doctor Corrected', (string) $row['name']);
        $this->assertSame('doctor.corrected@clinic.test', (string) $row['email']);
        $this->assertSame(
            '7654321',
            (string) DB::table('doctor_profiles')->where('user_id', $doctor)->value('license_number'),
        );
        $this->assertSame(1, DB::table('provider_audit_log')->where('action', 'member.updated')->count());
    }

    public function test_an_address_held_by_another_account_is_refused_and_nothing_changes(): void
    {
        $provider = $this->makeProvider();
        $member = $this->makeUser();
        $membershipId = $this->makeMembership($provider, $member);
        $other = $this->makeUser();
        $this->actingAs(User::query()->findOrFail($this->supervisorFor($provider)));

        $taken = (string) DB::table('users')->where('id', $other)->value('email');

        Livewire::test(ClinicAdmin::class, ['provider' => $provider])
            ->call('startEdit', $membershipId)
            ->set('editName', 'Someone Else')
            ->set('editEmail', $taken)
            ->call('saveEdit')
            ->assertSee(__('app.admin.member_refusals.email_taken'));

        $this->assertSame($taken, (string) DB::table('users')->where('id', $other)->value('email'));
        $this->assertNotSame('Someone Else', (string) DB::table('users')->where('id', $member)->value('name'));
    }

    public function test_suspension_asks_first_then_closes_the_member(): void
    {
        $provider = $this->makeProvider();
        $member = $this->makeUser();
        $membershipId = $this->makeMembership($provider, $member);
        $this->actingAs(User::query()->findOrFail($this->supervisorFor($provider)));

        $screen = Livewire::test(ClinicAdmin::class, ['provider' => $provider])
            ->call('askSuspend', $membershipId)
            ->assertSet('confirmingSuspend', $membershipId)
            ->assertSee(__('app.admin.suspend_confirm'));

        // Asking is not doing it.
        $this->assertSame('active', (string) DB::table('provider_memberships')->where('id', $membershipId)->value('status'));

        $screen->call('suspendMember')
            ->assertSet('confirmingSuspend', null)
            ->assertSee(__('app.admin.member_suspended'));

        $this->assertSame('suspended', (string) DB::table('provider_memberships')->where('id', $membershipId)->value('status'));
        $this->assertSame(1, DB::table('provider_audit_log')->where('action', 'member.suspended')->count());

        $screen->call('activateMember', $membershipId)
            ->assertSee(__('app.admin.member_activated'));

        $this->assertSame('active', (string) DB::table('provider_memberships')->where('id', $membershipId)->value('status'));
    }

    public function test_the_manager_cannot_suspend_themselves(): void
    {
        $provider = $this->makeProvider();
        $supervisor = $this->supervisorFor($provider);
        $this->actingAs(User::query()->findOrFail($supervisor));

        $ownMembership = (string) DB::table('provider_memberships')
            ->where('provider_id', $provider)
            ->where('user_id', $supervisor)
            ->value('id');

        Livewire::test(ClinicAdmin::class, ['provider' => $provider])
            ->call('askSuspend', $ownMembership)
            ->call('suspendMember')
            ->assertSee(__('app.admin.member_refusals.self_suspend'));

        $this->assertSame('active', (string) DB::table('provider_memberships')->where('id', $ownMembership)->value('status'));
    }

    public function test_a_receptionist_created_from_the_screen_can_open_the_desk(): void
    {
        $provider = $this->makeProvider();
        $this->actingAs(User::query()->findOrFail($this->supervisorFor($provider)));

        Livewire::test(ClinicAdmin::class, ['provider' => $provider])
            ->set('memberName', 'Reception Two')
            ->set('memberEmail', 'reception.two@clinic.test')
            ->set('memberPassword', 'Temporary!Pass123')
            ->set('memberRole', 'booking_employee')
            ->call('addMember')
            ->assertSee(__('app.admin.member_added'));

        $userId = (string) DB::table('users')->where('email', 'reception.two@clinic.test')->value('id');
        $membershipId = (string) DB::table('provider_memberships')->where('user_id', $userId)->value('id');

        $capabilities = DB::table('provider_capability_assignments')
            ->where('membership_id', $membershipId)
            ->where('status', 'active')
            ->pluck('capability')
            ->all();

        sort($capabilities);

        // The desk asks for `operations` and the money inside it for `finance`: without
        // them the new account exists and can open nothing.
        $this->assertSame(['finance', 'operations'], $capabilities);
    }

    public function test_suspending_a_doctor_closes_their_offerings_and_asks_the_patient_to_move(): void
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $doctor = $this->makeUser();
        $membershipId = $this->makeMembership($provider, $doctor);
        $doctorProfile = $this->makeDoctorProfile($doctor);
        $service = $this->makeService($provider);
        $offering = $this->makeOffering($provider, $branch, $doctorProfile, $service);
        $patientUser = $this->makeUser();
        $patient = $this->makePatient($patientUser);
        $appointment = $this->makeAppointment($provider, $branch, $offering, $doctorProfile, $patient, null);

        $this->actingAs(User::query()->findOrFail($this->supervisorFor($provider)));

        $screen = Livewire::test(ClinicAdmin::class, ['provider' => $provider])
            ->call('askSuspend', $membershipId)
            ->assertSee(__('app.admin.suspend_visits', ['count' => 1]));

        $screen->call('suspendMember')
            ->assertSee(__('app.admin.member_suspended_with_visits', ['count' => 1]));

        $this->assertSame('suspended', (string) DB::table('provider_memberships')->where('id', $membershipId)->value('status'));
        $this->assertSame('paused', (string) DB::table('doctor_service_branches')->where('id', $offering)->value('status'));

        // The visit stays confirmed: it is the clinic's to move, not to erase.
        $this->assertSame('confirmed', (string) DB::table('appointments')->where('id', $appointment)->value('status'));
        $this->assertSame(1, DB::table('outbox_events')->where('event_type', 'appointment.needs_reschedule')->count());
    }

    public function test_the_manager_sets_what_a_member_may_open(): void
    {
        $provider = $this->makeProvider();
        $member = $this->makeUser();
        $membershipId = $this->makeMembership($provider, $member);
        $this->actingAs(User::query()->findOrFail($this->supervisorFor($provider)));

        Livewire::test(ClinicAdmin::class, ['provider' => $provider])
            ->call('startEdit', $membershipId)
            ->set('editCapabilities', ['operations', 'collection'])
            ->call('saveEdit')
            ->assertSet('refusal', null)
            ->assertSee(__('app.admin.member_saved'));

        $capabilities = DB::table('provider_capability_assignments')
            ->where('membership_id', $membershipId)
            ->where('status', 'active')
            ->pluck('capability')
            ->all();

        sort($capabilities);

        $this->assertSame(['collection', 'operations'], $capabilities);
    }
}
