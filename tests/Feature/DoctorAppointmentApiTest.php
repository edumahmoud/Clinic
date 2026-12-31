<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * The doctor's own visits on the mobile app, and the two decisions they make.
 *
 * The scope is the doctor's own profile: another doctor's visit is invisible in the
 * list and refused on the move. Arrival and no-show take the same lifecycle the desk
 * takes, and the route works whether or not G-06 is open.
 */
final class DoctorAppointmentApiTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    /**
     * @return array{provider: string, branch: string, doctor: string, doctor_user: string, offering: string, patient: string, mine: string, theirs: string}
     */
    private function context(): array
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);

        $doctorUser = $this->makeUser();
        DB::table('users')->where('id', $doctorUser)->update(['name' => 'Dr Mine']);
        $doctor = $this->makeDoctorProfile($doctorUser);

        $otherUser = $this->makeUser();
        DB::table('users')->where('id', $otherUser)->update(['name' => 'Dr Other']);
        $other = $this->makeDoctorProfile($otherUser);

        $service = $this->makeService($provider);
        $offering = $this->makeOffering($provider, $branch, $doctor, $service);
        $otherOffering = $this->makeOffering($provider, $branch, $other, $service);

        $patient = $this->makePatient();

        $mine = $this->makeAppointment(
            $provider, $branch, $offering, $doctor, $patient, null,
            '2027-03-01 09:00:00', '2027-03-01 09:30:00',
        );

        $theirs = $this->makeAppointment(
            $provider, $branch, $otherOffering, $other, $patient, null,
            '2027-03-01 10:00:00', '2027-03-01 10:30:00',
        );

        return [
            'provider' => $provider,
            'branch' => $branch,
            'doctor' => $doctor,
            'doctor_user' => $doctorUser,
            'offering' => $offering,
            'patient' => $patient,
            'mine' => $mine,
            'theirs' => $theirs,
        ];
    }

    private function authenticate(string $userId): void
    {
        $user = User::query()->findOrFail($userId);

        $this->app['auth']->forgetGuards();

        $this->withToken((string) $user->createToken('doctor-appointments-test')->plainTextToken);
    }

    public function test_a_doctor_lists_only_their_own_visits(): void
    {
        $context = $this->context();
        $this->authenticate($context['doctor_user']);

        $response = $this->getJson('/api/v1/me/doctor/appointments?from=2027-03-01&to=2027-03-01');

        $response->assertOk()->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.id', $context['mine']);
        $response->assertJsonPath('data.0.patient_name', 'Fixture Patient');
        $response->assertJsonPath('data.0.service_name', 'استشارة');
        $response->assertJsonPath('data.0.branch_name', 'Fixture Branch');
        $response->assertJsonPath('data.0.status', 'confirmed');
        $response->assertJsonPath('data.0.can_confirm', true);
        $this->assertNotEmpty($response->json('data.0.booking_reference'));
        $this->assertNotEmpty($response->json('data.0.starts_at'));
    }

    public function test_the_filters_narrow_the_doctors_list(): void
    {
        $context = $this->context();
        $this->authenticate($context['doctor_user']);

        $this->getJson('/api/v1/me/doctor/appointments?from=2027-03-02&to=2027-03-02')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->getJson('/api/v1/me/doctor/appointments?status=completed')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->getJson('/api/v1/me/doctor/appointments?status=confirmed')
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_a_doctor_does_not_confirm_arrival_on_their_own_visit(): void
    {
        $context = $this->context();
        $this->authenticate($context['doctor_user']);

        // Arriving a patient is the desk's act: the reception, the branch manager, the
        // centre's manager. The doctor starts a visit the desk has already arrived and
        // the desk has already collected for, so this route refuses the word rather than
        // writing the same fact the door writes.
        $this->postJson('/api/v1/me/doctor/appointments/'.$context['mine'].'/confirm', ['action' => 'check-in'])
            ->assertStatus(409)
            ->assertJsonPath('reason', 'check_in_at_the_desk');

        $this->assertSame('confirmed', DB::table('appointments')->where('id', $context['mine'])->value('status'));
        $this->assertSame(
            0,
            DB::table('appointment_status_history')->where('appointment_id', $context['mine'])->count(),
        );
    }

    public function test_a_doctor_marks_a_past_visit_as_a_no_show(): void
    {
        $context = $this->context();

        DB::table('appointments')->where('id', $context['mine'])->update([
            'starts_at' => now()->subHours(3)->toDateTimeString(),
            'ends_at' => now()->subHours(2)->toDateTimeString(),
        ]);

        $this->authenticate($context['doctor_user']);

        $this->postJson('/api/v1/me/doctor/appointments/'.$context['mine'].'/confirm', ['action' => 'no-show'])
            ->assertOk()
            ->assertJsonPath('appointment.status', 'no_show');
    }

    public function test_a_visit_that_is_not_yet_due_cannot_be_marked_a_no_show(): void
    {
        $context = $this->context();
        $this->authenticate($context['doctor_user']);

        $this->postJson('/api/v1/me/doctor/appointments/'.$context['mine'].'/confirm', ['action' => 'no-show'])
            ->assertStatus(409)
            ->assertJsonPath('reason', 'no_show_too_early');
    }

    public function test_another_doctors_visit_is_refused_and_never_moved(): void
    {
        $context = $this->context();
        $this->authenticate($context['doctor_user']);

        $this->postJson('/api/v1/me/doctor/appointments/'.$context['theirs'].'/confirm', ['action' => 'check-in'])
            ->assertForbidden();

        $this->assertSame('confirmed', DB::table('appointments')->where('id', $context['theirs'])->value('status'));
    }

    public function test_a_role_that_is_not_a_doctor_is_refused_on_both_routes(): void
    {
        $context = $this->context();

        $staff = $this->makeUser();
        $membership = $this->makeMembership($context['provider'], $staff);
        $this->makeCapabilityGrant($context['provider'], $membership, 'operations');

        $this->authenticate($staff);

        $this->getJson('/api/v1/me/doctor/appointments')->assertForbidden();
        $this->postJson('/api/v1/me/doctor/appointments/'.$context['mine'].'/confirm', ['action' => 'check-in'])
            ->assertForbidden();

        $this->assertSame('confirmed', DB::table('appointments')->where('id', $context['mine'])->value('status'));
    }

    public function test_the_four_actions_are_accepted_and_anything_else_is_not(): void
    {
        $context = $this->context();
        $this->authenticate($context['doctor_user']);

        // start and complete are the doctor's own transitions now. They are valid
        // actions, so the state machine refuses them from `confirmed` instead of the
        // validator refusing the word.
        $this->postJson('/api/v1/me/doctor/appointments/'.$context['mine'].'/confirm', ['action' => 'complete'])
            ->assertStatus(409)
            ->assertJsonPath('reason', 'transition_not_allowed');

        $this->postJson('/api/v1/me/doctor/appointments/'.$context['mine'].'/confirm', ['action' => 'start'])
            ->assertStatus(409)
            ->assertJsonPath('reason', 'transition_not_allowed');

        // A word outside the four is still refused before anything is read.
        $this->postJson('/api/v1/me/doctor/appointments/'.$context['mine'].'/confirm', ['action' => 'approve'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('action');
    }

    public function test_the_arrival_refusal_is_not_the_public_transition_gate(): void
    {
        $context = $this->context();

        config(['gates.G-06.enabled' => false]);

        $this->authenticate($context['doctor_user']);

        // The gate is closed and the answer is still the arrival's own refusal, not the
        // gate's 503: a doctor who presses «حاضر» is told where it belongs.
        $this->postJson('/api/v1/me/doctor/appointments/'.$context['mine'].'/confirm', ['action' => 'check-in'])
            ->assertStatus(409)
            ->assertJsonPath('reason', 'check_in_at_the_desk');
    }

    public function test_a_guest_and_an_unknown_appointment_are_refused(): void
    {
        $context = $this->context();

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/me/doctor/appointments')->assertStatus(401);

        $this->authenticate($context['doctor_user']);

        $this->postJson('/api/v1/me/doctor/appointments/'.'00000000-0000-0000-0000-000000000000'.'/confirm', ['action' => 'check-in'])
            ->assertStatus(404);
    }
}
