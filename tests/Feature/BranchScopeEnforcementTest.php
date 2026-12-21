<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Booking\AppointmentHistory;
use App\Booking\BookingService;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * A grant made for one branch is a grant for that branch only.
 *
 * The route middleware checks the capability against the branch the client names, which
 * is fine as a first gate and useless as the only one: a member with `operations` on
 * branch A could name A and act on an appointment in branch B. The controllers now take
 * the branch from the appointment (or the obligation's appointment), so the branch the
 * client asks for cannot widen what it may touch.
 */
final class BranchScopeEnforcementTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_a_branch_grant_cannot_check_in_an_appointment_in_another_branch(): void
    {
        $context = $this->context();
        $this->actingAsBranchMember($context, $context['home_branch']);

        $this->postJson(
            '/api/v1/providers/'.$context['provider'].'/appointments/'.$context['appointment'].'/check-in',
            [],
        )->assertForbidden();

        $this->assertSame('confirmed', (string) DB::table('appointments')->where('id', $context['appointment'])->value('status'));
    }

    public function test_a_branch_grant_cannot_issue_a_check_in_pass_for_another_branch(): void
    {
        $context = $this->context();
        $this->actingAsBranchMember($context, $context['home_branch']);

        $this->postJson(
            '/api/v1/providers/'.$context['provider'].'/appointments/'.$context['appointment'].'/check-in-code',
        )->assertForbidden();

        $this->assertSame(0, DB::table('appointment_checkin_codes')->count());
    }

    public function test_a_branch_grant_cannot_take_money_for_another_branch(): void
    {
        $context = $this->context();
        $this->actingAsBranchMember($context, $context['home_branch']);

        $this->postJson(
            '/api/v1/providers/'.$context['provider'].'/obligations/'.$context['obligation'].'/payments',
            ['amount_minor' => 25000, 'method' => 'cash'],
            ['Idempotency-Key' => 'cross-branch'],
        )->assertForbidden();

        $this->assertSame(0, DB::table('payment_transactions')->count());
    }

    public function test_a_branch_grant_can_work_on_its_own_branch(): void
    {
        $context = $this->context();
        $this->actingAsBranchMember($context, $context['other_branch']);

        // The same member, granted the branch the appointment is actually in, gets through.
        $this->postJson(
            '/api/v1/providers/'.$context['provider'].'/appointments/'.$context['appointment'].'/check-in?branch_id='.$context['other_branch'],
            [],
        )->assertOk();

        $this->assertSame('checked_in', (string) DB::table('appointments')->where('id', $context['appointment'])->value('status'));
    }

    /**
     * @return array<string, string>
     */
    private function context(): array
    {
        $provider = $this->makeProvider();
        $home = $this->makeBranch($provider, 'HOME');
        $other = $this->makeBranch($provider, 'OTHER');
        $service = $this->makeService($provider);
        $doctor = $this->makeDoctorProfile();
        $offering = $this->makeOffering($provider, $other, $doctor, $service);
        $slot = $this->makeSlot($provider, $other, $offering, 1, '2027-11-01 09:00:00');
        $patient = $this->makePatient();
        $member = $this->makeUser();

        $booking = (app(BookingService::class))->book($provider, $slot, $patient, $member, (string) Str::uuid(), 'web', AppointmentHistory::PROVIDER);
        $appointmentId = (string) $booking->appointmentId;

        $obligation = (string) DB::table('payment_obligations')->where('appointment_id', $appointmentId)->value('id');

        return [
            'provider' => $provider,
            'home_branch' => $home,
            'other_branch' => $other,
            'appointment' => $appointmentId,
            'obligation' => $obligation,
            'member' => $member,
        ];
    }

    public function test_a_branch_grant_reads_the_patients_of_its_own_branch_only(): void
    {
        $context = $this->context();
        $this->actingAsBranchMember($context, $context['home_branch']);

        // Naming no branch is not a request for every branch.
        $this->getJson('/api/v1/providers/'.$context['provider'].'/patients')
            ->assertForbidden()
            ->assertJsonPath('reason', 'branch_scope_required');

        $this->getJson('/api/v1/providers/'.$context['provider'].'/patients?branch_id='.$context['home_branch'])
            ->assertOk()
            ->assertJsonCount(0, 'data');

        // The grant is for the home branch, so the other branch is refused outright
        // rather than filtered: the list is derived from appointments, and this member
        // may not see that branch's appointments at all.
        $this->getJson('/api/v1/providers/'.$context['provider'].'/patients?branch_id='.$context['other_branch'])
            ->assertForbidden();
    }

    /**
     * @param  array<string, string>  $context
     */
    private function actingAsBranchMember(array $context, string $branchId): void
    {
        Config::set('gates.G-01.enabled', true);

        $membershipId = $this->makeMembership($context['provider'], $context['member']);

        foreach (['operations', 'finance'] as $capability) {
            DB::table('provider_capability_assignments')->insert([
                'id' => (string) Str::uuid(),
                'provider_id' => $context['provider'],
                'membership_id' => $membershipId,
                'capability' => $capability,
                'branch_id' => $branchId,
                'status' => 'active',
                'starts_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $user = User::query()->findOrFail($context['member']);

        $this->app['auth']->forgetGuards();
        $this->withToken((string) $user->createToken('branch-scope-test')->plainTextToken);
    }
}
