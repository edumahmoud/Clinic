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
 * The two scheduling edits made by hand: a leave, and a single slot.
 *
 * The rules under test: a leave blocks the slots it covers in the same transaction, two
 * leaves may not overlap, a leave may not strand a patient who is already booked, a slot
 * with an appointment is never edited underneath it, and a moved slot may not collide
 * with another slot or land inside a leave.
 */
final class ScheduleEditApiTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_a_leave_blocks_the_slots_it_covers(): void
    {
        $context = $this->context();

        $response = $this->postJson($this->leavesPath($context), [
            'starts_at' => '2027-04-01 08:00:00',
            'ends_at' => '2027-04-01 18:00:00',
            'reason' => 'Annual leave',
        ]);

        $response->assertCreated();
        $response->assertJsonPath('leave.exception_type', 'leave');

        $this->assertSame('blocked', DB::table('appointment_slots')->where('id', $context['inside'])->value('status'));
        $this->assertSame('open', DB::table('appointment_slots')->where('id', $context['outside'])->value('status'));

        $this->getJson($this->leavesPath($context))->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_two_leaves_may_not_overlap(): void
    {
        $context = $this->context();

        $this->postJson($this->leavesPath($context), [
            'starts_at' => '2027-04-01 08:00:00',
            'ends_at' => '2027-04-01 18:00:00',
        ])->assertCreated();

        $this->postJson($this->leavesPath($context), [
            'starts_at' => '2027-04-01 12:00:00',
            'ends_at' => '2027-04-02 09:00:00',
        ])->assertStatus(409)->assertJsonPath('reason', 'leave_overlaps_existing');
    }

    public function test_a_leave_may_not_strand_a_booked_patient(): void
    {
        $context = $this->context();

        DB::table('appointments')->insert([
            'id' => (string) Str::uuid(),
            'booking_reference' => 'CF-LEAVE1',
            'provider_id' => $context['provider'],
            'branch_id' => $context['branch'],
            'patient_id' => $context['patient'],
            'doctor_profile_id' => $context['doctor'],
            'offering_id' => $context['offering'],
            'slot_id' => $context['inside'],
            'booking_mode' => 'instant',
            'booking_channel' => 'web',
            'starts_at' => '2027-04-01 09:00:00',
            'ends_at' => '2027-04-01 09:30:00',
            'duration_minutes' => 30,
            'price_minor' => 25000,
            'currency' => 'EGP',
            'status' => 'confirmed',
        ]);

        $this->postJson($this->leavesPath($context), [
            'starts_at' => '2027-04-01 08:00:00',
            'ends_at' => '2027-04-01 18:00:00',
        ])->assertStatus(409)->assertJsonPath('reason', 'leave_would_strand_appointments');
    }

    public function test_a_slot_is_closed_and_reopened(): void
    {
        $context = $this->context();

        $this->patchJson($this->slotPath($context, $context['inside']), ['status' => 'blocked'])
            ->assertOk()
            ->assertJsonPath('slot.status', 'blocked');

        $this->patchJson($this->slotPath($context, $context['inside']), ['status' => 'open'])
            ->assertOk()
            ->assertJsonPath('slot.status', 'open');
    }

    public function test_a_slot_with_an_appointment_is_not_edited(): void
    {
        $context = $this->context();

        DB::table('appointments')->insert([
            'id' => (string) Str::uuid(),
            'booking_reference' => 'CF-LEAVE2',
            'provider_id' => $context['provider'],
            'branch_id' => $context['branch'],
            'patient_id' => $context['patient'],
            'doctor_profile_id' => $context['doctor'],
            'offering_id' => $context['offering'],
            'slot_id' => $context['inside'],
            'booking_mode' => 'instant',
            'booking_channel' => 'web',
            'starts_at' => '2027-04-01 09:00:00',
            'ends_at' => '2027-04-01 09:30:00',
            'duration_minutes' => 30,
            'price_minor' => 25000,
            'currency' => 'EGP',
            'status' => 'confirmed',
        ]);

        $this->patchJson($this->slotPath($context, $context['inside']), ['status' => 'blocked'])
            ->assertStatus(409)
            ->assertJsonPath('reason', 'slot_has_an_appointment');
    }

    public function test_a_moved_slot_may_not_collide_or_land_inside_a_leave(): void
    {
        $context = $this->context();

        $this->patchJson($this->slotPath($context, $context['inside']), [
            'starts_at' => '2027-04-01 11:00:00',
            'ends_at' => '2027-04-01 11:30:00',
        ])->assertStatus(409)->assertJsonPath('reason', 'slot_overlaps_another_slot');

        $this->postJson($this->leavesPath($context), [
            'starts_at' => '2027-04-01 14:00:00',
            'ends_at' => '2027-04-01 18:00:00',
        ])->assertCreated();

        $this->patchJson($this->slotPath($context, $context['inside']), [
            'starts_at' => '2027-04-01 15:00:00',
            'ends_at' => '2027-04-01 15:30:00',
        ])->assertStatus(409)->assertJsonPath('reason', 'slot_inside_a_leave');
    }

    public function test_a_member_without_the_staff_role_cannot_edit(): void
    {
        $context = $this->context();
        $employee = $this->makeUser();
        $this->makeMembership($context['provider'], $employee);

        $this->authenticate($employee);

        $this->postJson($this->leavesPath($context), [
            'starts_at' => '2027-04-05 08:00:00',
            'ends_at' => '2027-04-05 12:00:00',
        ])->assertForbidden();

        $this->patchJson($this->slotPath($context, $context['inside']), ['status' => 'blocked'])
            ->assertForbidden();
    }

    /**
     * @param  array<string, string>  $context
     */
    private function leavesPath(array $context): string
    {
        return '/api/v1/providers/'.$context['provider'].'/offerings/'.$context['offering'].'/leaves';
    }

    /**
     * @param  array<string, string>  $context
     */
    private function slotPath(array $context, string $slot): string
    {
        return '/api/v1/providers/'.$context['provider'].'/slots/'.$slot;
    }

    /**
     * @return array<string, string>
     */
    private function context(): array
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $doctor = $this->makeDoctorProfile();
        $service = $this->makeService($provider);
        $offering = $this->makeOffering($provider, $branch, $doctor, $service);
        $this->makeSchedule($provider, $offering);

        $inside = $this->makeSlot($provider, $branch, $offering, 1, '2027-04-01 09:00:00');
        $this->makeSlot($provider, $branch, $offering, 1, '2027-04-01 11:00:00');
        $outside = $this->makeSlot($provider, $branch, $offering, 1, '2027-04-02 09:00:00');

        $patient = $this->makePatient();

        $supervisor = $this->makeUser();
        $membership = $this->makeMembership($provider, $supervisor);
        DB::table('provider_role_assignments')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $provider,
            'membership_id' => $membership,
            'role' => 'provider_supervisor',
            'status' => 'active',
            'starts_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->authenticate($supervisor);

        return [
            'provider' => $provider,
            'branch' => $branch,
            'doctor' => $doctor,
            'offering' => $offering,
            'inside' => $inside,
            'outside' => $outside,
            'patient' => $patient,
            'supervisor' => $supervisor,
        ];
    }

    private function authenticate(string $userId): void
    {
        $user = User::query()->findOrFail($userId);

        $this->app['auth']->forgetGuards();

        $this->withToken((string) $user->createToken('schedule-edit-api-test')->plainTextToken);
    }
}
