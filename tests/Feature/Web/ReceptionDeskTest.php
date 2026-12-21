<?php

declare(strict_types=1);

namespace Tests\Feature\Web;

use App\Livewire\ReceptionDesk;
use App\Models\User;
use App\Support\Display;
use App\Support\FeatureGate;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * The front desk works from this screen, so the two things it must get right are the
 * branch it may touch and the state machine it may move.
 *
 * The grant is checked on mount and again on every action, against the appointment's own
 * branch; the transition is the AppointmentLifecycle the API uses; and G-06 closes the
 * actions the same way it closes the API route.
 */
final class ReceptionDeskTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_the_desk_lists_todays_appointments_for_the_branch(): void
    {
        $context = $this->context();

        Livewire::test(ReceptionDesk::class, ['provider' => $context['provider'], 'branch' => $context['branch']])
            ->assertOk()
            ->assertSee('Fixture Patient')
            ->assertSee($context['reference'])
            ->assertSee(__('app.desk.action.check-in'));
    }

    public function test_a_member_without_the_operations_grant_cannot_open_the_desk(): void
    {
        $context = $this->context(withGrant: false);
        $this->actingAs(User::query()->findOrFail($context['member']));

        $this->get('/app/desk/'.$context['provider'].'/'.$context['branch'])->assertForbidden();
    }

    public function test_checking_in_moves_the_appointment_through_the_state_machine(): void
    {
        $context = $this->context();

        Livewire::test(ReceptionDesk::class, ['provider' => $context['provider'], 'branch' => $context['branch']])
            ->call('act', $context['appointment'], 'check-in')
            ->assertSee(__('app.desk.done.check-in'));

        $this->assertSame('checked_in', (string) DB::table('appointments')->where('id', $context['appointment'])->value('status'));
        $this->assertSame(1, DB::table('appointment_status_history')->where('appointment_id', $context['appointment'])->count());
    }

    public function test_the_receipt_button_waits_for_the_patient_to_arrive(): void
    {
        $context = $this->context();

        // Booked, nobody at the desk yet: there is no visit to receipt.
        Livewire::test(ReceptionDesk::class, ['provider' => $context['provider'], 'branch' => $context['branch']])
            ->assertOk()
            ->assertDontSee(__('app.receipt.title'));

        DB::table('appointments')->where('id', $context['appointment'])->update(['status' => 'checked_in']);

        Livewire::test(ReceptionDesk::class, ['provider' => $context['provider'], 'branch' => $context['branch']])
            ->assertOk()
            ->assertSee(__('app.receipt.title'));
    }

    public function test_the_desk_no_longer_prints_the_kill_switch_on_the_page(): void
    {
        $context = $this->context();

        config(['gates.G-06.enabled' => false]);

        Livewire::test(ReceptionDesk::class, ['provider' => $context['provider'], 'branch' => $context['branch']])
            ->assertOk()
            ->assertDontSee(__('app.desk.gate_closed'));
    }

    public function test_an_action_on_an_appointment_in_another_branch_is_refused(): void
    {
        $context = $this->context();
        $otherBranch = $this->makeBranch($context['provider'], 'OTHER');
        $foreign = $this->makeAppointment(
            $context['provider'],
            $otherBranch,
            $context['offering'],
            $context['doctor'],
            $context['patient'],
            null,
            $this->todayAt(11),
            $this->todayAt(11, 30),
        );

        Livewire::test(ReceptionDesk::class, ['provider' => $context['provider'], 'branch' => $context['branch']])
            ->call('act', $foreign, 'check-in')
            ->assertSee(__('app.refusals.branch_scope_forbidden'));

        $this->assertSame('confirmed', (string) DB::table('appointments')->where('id', $foreign)->value('status'));
    }

    public function test_the_gate_closes_the_actions_the_same_way_it_closes_the_api(): void
    {
        $context = $this->context();
        Config::set('gates.G-06.enabled', false);

        $this->assertFalse(FeatureGate::enabled('G-06'));

        Livewire::test(ReceptionDesk::class, ['provider' => $context['provider'], 'branch' => $context['branch']])
            ->call('act', $context['appointment'], 'check-in')
            ->assertSee(FeatureGate::message('G-06'));

        $this->assertSame('confirmed', (string) DB::table('appointments')->where('id', $context['appointment'])->value('status'));
    }

    public function test_a_visit_whose_time_has_passed_leaves_the_desk_list(): void
    {
        // A fixed morning, not the clock the machine happens to have: a suite that runs
        // at 00:03 must not decide that 00:05 has already happened.
        $this->travelTo(CarbonImmutable::parse('2026-12-20 10:00:00', 'Africa/Cairo'));

        $context = $this->context();

        // 00:05 today: the desk is open, the visit's half hour is behind it.
        $passed = $this->makeAppointment(
            $context['provider'],
            $context['branch'],
            $context['offering'],
            $context['doctor'],
            $context['patient'],
            null,
            $this->todayAt(0, 5),
            $this->todayAt(0, 35),
        );

        $reference = (string) DB::table('appointments')->where('id', $passed)->value('booking_reference');

        Livewire::test(ReceptionDesk::class, ['provider' => $context['provider'], 'branch' => $context['branch']])
            ->assertDontSee($reference)
            ->assertSee(__('app.desk.past_note', ['count' => Display::number(1)]));
    }

    public function test_the_day_boundary_is_the_branchs_midnight_and_not_utcs(): void
    {
        // Half past midnight in Cairo is still the previous evening in UTC. The desk's
        // day is the branch's: the visit just after midnight belongs to it, and the one
        // from late yesterday does not.
        //
        // The hour is handed to the fixture rather than travelled to here, because the
        // desk drops a visit once its half hour is behind it: at eight in the morning the
        // visit that ended at 00:45 is gone from the list for a reason that has nothing to
        // do with which day it belongs to.
        $context = $this->context(at: '2026-12-20 00:30:00');

        $inside = $this->makeAppointment(
            $context['provider'],
            $context['branch'],
            $context['offering'],
            $context['doctor'],
            $context['patient'],
            null,
            '2026-12-19 22:15:00',
            '2026-12-19 22:45:00',
        );

        $lateYesterday = $this->makeAppointment(
            $context['provider'],
            $context['branch'],
            $context['offering'],
            $context['doctor'],
            $context['patient'],
            null,
            '2026-12-19 21:45:00',
            '2026-12-19 22:00:00',
        );

        $insideReference = (string) DB::table('appointments')->where('id', $inside)->value('booking_reference');
        $yesterdayReference = (string) DB::table('appointments')->where('id', $lateYesterday)->value('booking_reference');

        Livewire::test(ReceptionDesk::class, ['provider' => $context['provider'], 'branch' => $context['branch']])
            ->assertSee($insideReference)
            ->assertDontSee($yesterdayReference);
    }

    private function todayAt(int $hour, int $minute = 0): string
    {
        return CarbonImmutable::now('Africa/Cairo')->startOfDay()->setTime($hour, $minute)->utc()->toDateTimeString();
    }

    /**
     * @return array<string, string>
     */
    private function context(bool $withGrant = true, ?string $at = null): array
    {
        // The desk's list is today's work, and a visit whose time has passed leaves it.
        // The fixture day starts in the morning so its 09:00 visits are still ahead, and a
        // test whose subject is the hour brings its own.
        $this->travelTo($at === null
            ? CarbonImmutable::now('Africa/Cairo')->startOfDay()->setTime(8, 0)
            : CarbonImmutable::parse($at, 'Africa/Cairo'));

        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $service = $this->makeService($provider);
        $doctor = $this->makeDoctorProfile();
        $offering = $this->makeOffering($provider, $branch, $doctor, $service);
        $patient = $this->makePatient();
        $member = $this->makeUser();

        $membership = $this->makeMembership($provider, $member);

        if ($withGrant) {
            DB::table('provider_capability_assignments')->insert([
                'id' => (string) Str::uuid(),
                'provider_id' => $provider,
                'membership_id' => $membership,
                'capability' => 'operations',
                'branch_id' => $branch,
                'status' => 'active',
                'starts_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $appointment = $this->makeAppointment(
            $provider,
            $branch,
            $offering,
            $doctor,
            $patient,
            null,
            $this->todayAt(9),
            $this->todayAt(9, 30),
        );

        $this->actingAs(User::query()->findOrFail($member));

        return [
            'provider' => $provider,
            'branch' => $branch,
            'offering' => $offering,
            'doctor' => $doctor,
            'patient' => $patient,
            'member' => $member,
            'appointment' => $appointment,
            'reference' => (string) DB::table('appointments')->where('id', $appointment)->value('booking_reference'),
        ];
    }
}
