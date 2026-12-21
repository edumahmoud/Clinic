<?php

declare(strict_types=1);

namespace Tests\Feature\Web;

use App\Livewire\ReceptionDesk;
use App\Models\User;
use App\Support\StaffPresence;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * Who of the team is on the system now, and in what state.
 *
 * A doctor's state comes from their published week, their apology and whether they are
 * signed in; a booking employee has no published week, so they are active while signed in
 * and unavailable otherwise. The manager reads it; the desk works without it.
 */
final class StaffPresenceTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_the_manager_sees_the_booking_employee_who_is_signed_in(): void
    {
        $clinic = $this->clinic();
        $desk = $this->member($clinic['provider'], 'booking_employee');

        DB::table('users')->where('id', $desk)->update(['name' => 'Sara Reception']);
        $this->signedIn($desk);

        $this->actingAs(User::query()->findOrFail($clinic['manager']));

        Livewire::test(ReceptionDesk::class, ['provider' => $clinic['provider'], 'branch' => $clinic['branch']])
            ->assertOk()
            ->assertSee(__('app.desk.presence'))
            ->assertSee('Sara Reception')
            ->assertSee(__('app.desk.presence_status.active'));
    }

    public function test_a_booking_employee_who_is_not_signed_in_is_unavailable(): void
    {
        $clinic = $this->clinic();
        $desk = $this->member($clinic['provider'], 'booking_employee');

        DB::table('users')->where('id', $desk)->update(['name' => 'Sara Reception']);
        $this->signedIn($desk, 40);

        $this->actingAs(User::query()->findOrFail($clinic['manager']));

        Livewire::test(ReceptionDesk::class, ['provider' => $clinic['provider'], 'branch' => $clinic['branch']])
            ->assertOk()
            ->assertSee('Sara Reception')
            ->assertSee(__('app.desk.presence_status.unavailable'))
            ->assertDontSee(__('app.desk.presence_status.absent'));
    }

    public function test_a_doctor_inside_their_hours_and_signed_in_is_active(): void
    {
        $clinic = $this->clinic();
        $doctor = $this->doctor($clinic['provider'], $clinic['branch'], 'Dr Nour', 'تقويم');

        $this->hours($clinic['provider'], $doctor['offering'], 0, '09:00:00', '17:00:00');
        $this->signedIn($doctor['user']);

        $this->actingAs(User::query()->findOrFail($clinic['manager']));

        Livewire::test(ReceptionDesk::class, ['provider' => $clinic['provider'], 'branch' => $clinic['branch']])
            ->assertOk()
            ->assertSee('Dr Nour')
            ->assertSee('تقويم')
            ->assertSee(__('app.desk.presence_status.active'));
    }

    public function test_a_doctor_inside_their_hours_and_not_signed_in_is_absent(): void
    {
        $clinic = $this->clinic();
        $doctor = $this->doctor($clinic['provider'], $clinic['branch'], 'Dr Nour', null);

        $this->hours($clinic['provider'], $doctor['offering'], 0, '09:00:00', '17:00:00');

        $this->actingAs(User::query()->findOrFail($clinic['manager']));

        Livewire::test(ReceptionDesk::class, ['provider' => $clinic['provider'], 'branch' => $clinic['branch']])
            ->assertOk()
            ->assertSee('Dr Nour')
            ->assertSee(__('app.desk.presence_status.absent'));
    }

    public function test_an_apology_wins_over_being_absent(): void
    {
        $clinic = $this->clinic();
        $doctor = $this->doctor($clinic['provider'], $clinic['branch'], 'Dr Nour', null);

        $schedule = $this->hours($clinic['provider'], $doctor['offering'], 0, '09:00:00', '17:00:00');
        $this->away($clinic['provider'], $schedule);

        $this->actingAs(User::query()->findOrFail($clinic['manager']));

        Livewire::test(ReceptionDesk::class, ['provider' => $clinic['provider'], 'branch' => $clinic['branch']])
            ->assertOk()
            ->assertSee('Dr Nour')
            ->assertSee(__('app.desk.presence_status.apology'));
    }

    public function test_an_apology_that_starts_later_does_not_turn_the_card_yet(): void
    {
        $clinic = $this->clinic();
        $doctor = $this->doctor($clinic['provider'], $clinic['branch'], 'Dr Nour', null);

        $schedule = $this->hours($clinic['provider'], $doctor['offering'], 0, '09:00:00', '17:00:00');
        $this->away($clinic['provider'], $schedule, '14:00:00', '18:00:00');

        $this->actingAs(User::query()->findOrFail($clinic['manager']));

        Livewire::test(ReceptionDesk::class, ['provider' => $clinic['provider'], 'branch' => $clinic['branch']])
            ->assertOk()
            ->assertSee('Dr Nour')
            ->assertSee(__('app.desk.presence_status.absent'))
            ->assertDontSee(__('app.desk.presence_status.apology'));
    }

    public function test_a_doctor_outside_their_hours_is_off_duty(): void
    {
        $clinic = $this->clinic();
        $doctor = $this->doctor($clinic['provider'], $clinic['branch'], 'Dr Nour', null);

        $this->hours($clinic['provider'], $doctor['offering'], 0, '18:00:00', '22:00:00');

        $this->actingAs(User::query()->findOrFail($clinic['manager']));

        Livewire::test(ReceptionDesk::class, ['provider' => $clinic['provider'], 'branch' => $clinic['branch']])
            ->assertOk()
            ->assertSee('Dr Nour')
            ->assertSee(__('app.desk.presence_status.off_duty'));
    }

    public function test_a_suspended_account_is_not_on_the_list(): void
    {
        $clinic = $this->clinic();
        $desk = $this->member($clinic['provider'], 'booking_employee');

        DB::table('users')->where('id', $desk)->update(['name' => 'Sara Reception', 'account_status' => 'suspended']);
        $this->signedIn($desk);

        $this->actingAs(User::query()->findOrFail($clinic['manager']));

        // The membership still says active; the account does not. Nobody the desk cannot
        // reach is offered to it, and no state is drawn for them either.
        Livewire::test(ReceptionDesk::class, ['provider' => $clinic['provider'], 'branch' => $clinic['branch']])
            ->assertOk()
            ->assertDontSee('Sara Reception');
    }

    public function test_a_person_who_holds_two_team_roles_is_one_line(): void
    {
        $clinic = $this->clinic();
        $doctor = $this->doctor($clinic['provider'], $clinic['branch'], 'Dr Nour', null);
        $this->signedIn($doctor['user']);

        $membership = (string) DB::table('provider_memberships')
            ->where('provider_id', $clinic['provider'])
            ->where('user_id', $doctor['user'])
            ->value('id');

        DB::table('provider_role_assignments')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $clinic['provider'],
            'membership_id' => $membership,
            'role' => 'booking_employee',
            'status' => 'active',
            'starts_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $rows = StaffPresence::available($clinic['provider']);

        $this->assertCount(1, array_filter($rows, static fn (array $row): bool => $row['name'] === 'Dr Nour'));
    }

    public function test_the_manager_narrows_the_list_by_name_and_by_role(): void
    {
        $clinic = $this->clinic();
        $sara = $this->member($clinic['provider'], 'booking_employee');
        $hoda = $this->member($clinic['provider'], 'booking_employee');

        DB::table('users')->where('id', $sara)->update(['name' => 'Sara Reception']);
        DB::table('users')->where('id', $hoda)->update(['name' => 'Hoda Desk']);
        $this->signedIn($sara);
        $this->signedIn($hoda);

        $this->actingAs(User::query()->findOrFail($clinic['manager']));

        Livewire::test(ReceptionDesk::class, ['provider' => $clinic['provider'], 'branch' => $clinic['branch']])
            ->set('presenceSearch', 'sara')
            ->assertSee('Sara Reception')
            ->assertDontSee('Hoda Desk')
            ->set('presenceSearch', __('app.roles.booking_employee'))
            ->assertSee('Sara Reception')
            ->assertSee('Hoda Desk')
            ->set('presenceSearch', 'nobody')
            ->assertSee(__('app.desk.presence_no_match'));
    }

    public function test_the_desk_employee_does_not_get_the_list(): void
    {
        $clinic = $this->clinic();
        $desk = $this->member($clinic['provider'], 'booking_employee');

        DB::table('users')->where('id', $clinic['manager'])->update(['name' => 'Mona Manager']);
        $this->signedIn($clinic['manager']);
        $this->signedIn($desk);

        $this->grantOperations($clinic['provider'], $clinic['branch'], $desk);
        $this->actingAs(User::query()->findOrFail($desk));

        Livewire::test(ReceptionDesk::class, ['provider' => $clinic['provider'], 'branch' => $clinic['branch']])
            ->assertOk()
            ->assertDontSee(__('app.desk.presence'))
            ->assertDontSee('Mona Manager');
    }

    /**
     * The clinic the desk belongs to, at ten in the morning on a Sunday.
     *
     * @return array{provider: string, branch: string, manager: string}
     */
    private function clinic(): array
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-20 10:00:00', 'Africa/Cairo'));

        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $manager = $this->member($provider, 'provider_supervisor');

        return ['provider' => $provider, 'branch' => $branch, 'manager' => $manager];
    }

    private function member(string $providerId, string $role, ?string $userId = null): string
    {
        $userId ??= $this->makeUser();
        $membershipId = $this->makeMembership($providerId, $userId);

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

        return $userId;
    }

    /**
     * A doctor on the team, with an offering in the branch and a specialty when one is named.
     *
     * @return array{user: string, profile: string, offering: string}
     */
    private function doctor(string $providerId, string $branchId, string $name, ?string $specialty): array
    {
        $userId = $this->makeUser();
        DB::table('users')->where('id', $userId)->update(['name' => $name]);

        $profile = $this->makeDoctorProfile($userId);
        $this->member($providerId, 'doctor', $userId);

        $service = $this->makeService($providerId);
        $offering = $this->makeOffering($providerId, $branchId, $profile, $service);
        $this->makeAffiliation($providerId, $profile, $branchId);

        if ($specialty !== null) {
            $specialtyId = (string) Str::uuid();
            DB::table('specialties')->insert([
                'id' => $specialtyId,
                'provider_id' => $providerId,
                'name' => $specialty,
                'sort_order' => 1,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('doctor_affiliations')
                ->where('provider_id', $providerId)
                ->where('doctor_profile_id', $profile)
                ->update(['specialty_id' => $specialtyId]);
        }

        return ['user' => $userId, 'profile' => $profile, 'offering' => $offering];
    }

    /** The doctor's published week for one weekday, and the schedule it hangs on. */
    private function hours(string $providerId, string $offeringId, int $weekday, string $from, string $to): string
    {
        $schedule = $this->makeSchedule($providerId, $offeringId);

        DB::table('doctor_schedule_rules')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $providerId,
            'schedule_id' => $schedule,
            'weekday' => $weekday,
            'local_start' => $from,
            'local_end' => $to,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $schedule;
    }

    private function away(string $providerId, string $scheduleId, string $from = '00:00:00', string $to = '23:59:00'): void
    {
        DB::table('schedule_exceptions')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $providerId,
            'schedule_id' => $scheduleId,
            'exception_type' => 'leave',
            'starts_at' => CarbonImmutable::parse('2026-12-20 '.$from, 'Africa/Cairo')->utc()->toDateTimeString(),
            'ends_at' => CarbonImmutable::parse('2026-12-20 '.$to, 'Africa/Cairo')->utc()->toDateTimeString(),
            'approval_state' => 'approved',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function signedIn(string $userId, int $minutesAgo = 0): void
    {
        DB::table('sessions')->insert([
            'id' => Str::random(40),
            'user_id' => $userId,
            'payload' => '',
            'last_activity' => now()->subMinutes($minutesAgo)->getTimestamp(),
        ]);
    }

    private function grantOperations(string $providerId, string $branchId, string $userId): void
    {
        $membershipId = (string) DB::table('provider_memberships')
            ->where('provider_id', $providerId)
            ->where('user_id', $userId)
            ->value('id');

        DB::table('provider_capability_assignments')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $providerId,
            'membership_id' => $membershipId,
            'capability' => 'operations',
            'branch_id' => $branchId,
            'status' => 'active',
            'starts_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
