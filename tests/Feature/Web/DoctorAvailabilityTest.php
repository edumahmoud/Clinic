<?php

declare(strict_types=1);

namespace Tests\Feature\Web;

use App\Livewire\DoctorAvailability;
use App\Livewire\ScheduleEditor;
use App\Models\User;
use App\Support\Display;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * The clinic sets the doctor's week; the doctor reads it.
 *
 * A supervisor, or a member holding the `staff` grant, writes and publishes. A doctor
 * opens their own week to see it, and every write on it is refused with the note that the
 * centre sets the hours. A doctor walking a request onto another doctor's offering is
 * refused at the mount, because the properties a browser sends are not evidence of who
 * owns the diary.
 */
final class DoctorAvailabilityTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_a_doctor_reads_their_own_week_and_does_not_write_it(): void
    {
        $context = $this->doctorContext();

        // The page opens for the doctor, says who sets the hours, and offers no pen.
        $this->followingRedirects()->get(route('schedule.legacy', ['provider' => $context['provider'], 'offering' => $context['offering']]))
            ->assertOk()
            ->assertSee(__('app.schedule.managed_by_admin'))
            ->assertDontSee(__('app.schedule.publish_hint'))
            ->assertDontSee(__('app.schedule.add_leave'));

        Livewire::test(ScheduleEditor::class, ['provider' => $context['provider'], 'offering' => $context['offering']])
            ->set('rules.2.open', true)
            ->set('rules.2.start', '10:00')
            ->set('rules.2.end', '13:00')
            ->call('publish')
            ->assertSee(__('app.schedule.refusals.managed_by_admin'))
            ->set('leaveDate', '2027-06-11')
            ->call('addLeave')
            ->assertSee(__('app.schedule.refusals.managed_by_admin'));

        // Nothing was written: the week is still the one the clinic published.
        $this->assertSame(0, DB::table('doctor_schedules')
            ->where('provider_id', $context['provider'])
            ->where('offering_id', $context['offering'])
            ->where('schedule_version', 2)
            ->count());
        $this->assertSame(0, DB::table('schedule_exceptions')->count());
    }

    public function test_the_desk_cannot_open_a_doctors_week(): void
    {
        $context = $this->doctorContext();
        $this->actingAsGranted($context['provider'], 'operations');

        $this->followingRedirects()->get(route('schedule.legacy', ['provider' => $context['provider'], 'offering' => $context['offering']]))
            ->assertForbidden();
    }

    public function test_a_member_with_the_staff_grant_publishes_any_doctors_week(): void
    {
        $context = $this->doctorContext();
        $this->actingAsGranted($context['provider'], 'staff');

        Livewire::test(ScheduleEditor::class, ['provider' => $context['provider'], 'offering' => $context['offering']])
            ->set('rules.4.open', true)
            ->set('rules.4.start', '09:00')
            ->set('rules.4.end', '12:00')
            ->call('publish')
            ->assertSee(__('app.schedule.published'));

        $this->assertSame(1, DB::table('doctor_schedules')
            ->where('provider_id', $context['provider'])
            ->where('offering_id', $context['offering'])
            ->where('status', 'published')
            ->count());
    }

    public function test_a_doctor_cannot_open_another_doctors_week(): void
    {
        $context = $this->doctorContext();

        $this->followingRedirects()->get(route('schedule.legacy', ['provider' => $context['provider'], 'offering' => $context['other_offering']]))
            ->assertForbidden();
    }

    public function test_a_doctor_cannot_publish_another_doctors_week_by_naming_it(): void
    {
        $context = $this->doctorContext();

        Livewire::test(ScheduleEditor::class, ['provider' => $context['provider'], 'offering' => $context['offering']])
            ->set('offering', $context['other_offering'])
            ->set('rules.2.open', true)
            ->set('rules.2.start', '10:00')
            ->set('rules.2.end', '13:00')
            ->call('publish')
            ->assertSee(__('app.schedule.refusals.not_yours'));

        $this->assertSame(0, DB::table('doctor_schedules')
            ->where('provider_id', $context['provider'])
            ->where('offering_id', $context['other_offering'])
            ->where('schedule_version', 2)
            ->count());
    }

    public function test_a_doctor_cannot_take_a_day_off_on_another_doctors_week(): void
    {
        $context = $this->doctorContext();

        Livewire::test(ScheduleEditor::class, ['provider' => $context['provider'], 'offering' => $context['offering']])
            ->set('offering', $context['other_offering'])
            ->set('leaveDate', '2027-06-11')
            ->call('addLeave')
            ->assertSee(__('app.schedule.refusals.not_yours'));

        $this->assertSame(0, DB::table('schedule_exceptions')->count());
    }

    public function test_the_clinic_manager_still_edits_any_doctors_week(): void
    {
        $context = $this->doctorContext();
        $this->actingAsSupervisor($context['provider']);

        Livewire::test(ScheduleEditor::class, ['provider' => $context['provider'], 'offering' => $context['other_offering']])
            ->set('rules.3.open', true)
            ->set('rules.3.start', '09:00')
            ->set('rules.3.end', '11:00')
            ->call('publish')
            ->assertSee(__('app.schedule.published'));

        $this->assertSame(1, DB::table('doctor_schedules')
            ->where('provider_id', $context['provider'])
            ->where('offering_id', $context['other_offering'])
            ->where('status', 'published')
            ->count());
    }

    public function test_the_doctors_screen_lists_only_their_own_services(): void
    {
        $context = $this->doctorContext();

        Livewire::test(DoctorAvailability::class, ['provider' => $context['provider']])
            ->assertOk()
            ->assertSee($context['service_name'])
            ->assertDontSee($context['other_service_name'])
            ->assertSee(__('app.schedule.managed_by_admin'));
    }

    public function test_a_doctor_records_an_apology_and_the_visits_inside_it_are_cancelled(): void
    {
        $context = $this->doctorContext();

        $visit = $this->makeAppointment(
            $context['provider'],
            $context['branch'],
            $context['offering'],
            $context['doctor'],
            $this->makePatient(),
            null,
            '2027-06-10 10:00:00',
            '2027-06-10 10:30:00',
        );

        Livewire::test(DoctorAvailability::class, ['provider' => $context['provider']])
            ->set('apologyFrom', '2027-06-10')
            ->set('apologyTo', '2027-06-10')
            ->set('apologyReason', 'Conference')
            ->call('askApology', $context['offering'])
            ->assertSet('confirmingApology', true)
            ->call('confirmApology')
            ->assertSet('confirmingApology', false)
            ->assertSee(__('app.availability.apology_recorded', [
                'cancelled' => Display::number(1),
                'refunds' => Display::number(0),
            ]));

        $this->assertSame('cancelled_by_provider', (string) DB::table('appointments')->where('id', $visit)->value('status'));
        $this->assertSame(1, DB::table('schedule_exceptions')->where('provider_id', $context['provider'])->count());
    }

    public function test_a_doctor_cannot_apologise_on_another_doctors_offering(): void
    {
        $context = $this->doctorContext();

        Livewire::test(DoctorAvailability::class, ['provider' => $context['provider']])
            ->set('apologyFrom', '2027-06-10')
            ->set('apologyTo', '2027-06-10')
            ->call('askApology', $context['other_offering'])
            ->assertSee(__('app.availability.not_yours'));

        $this->assertSame(0, DB::table('schedule_exceptions')->count());
    }

    public function test_an_account_with_no_doctor_profile_has_no_diary(): void
    {
        $context = $this->doctorContext();

        $this->actingAs(User::query()->findOrFail($this->makeUser()));

        $this->get(route('doctor.availability', ['provider' => $context['provider']]))
            ->assertForbidden();
    }

    /**
     * One clinic, one doctor with a week, and a second doctor whose offering is the one
     * every refusal names.
     *
     * @return array<string, string>
     */
    private function doctorContext(): array
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $service = $this->makeService($provider);
        $otherService = $this->makeService($provider, 'FOLLOWUP');
        DB::table('provider_services')->where('id', $otherService)->update(['name_ar' => 'متابعة']);

        $doctorUser = $this->makeUser();
        $doctor = $this->makeDoctorProfile($doctorUser);
        $this->makeMembership($provider, $doctorUser);

        $offering = $this->makeOffering($provider, $branch, $doctor, $service);
        $otherOffering = $this->makeOffering($provider, $branch, $this->makeDoctorProfile(), $otherService);

        // A leave closes a week that is published; without one there is nothing to close.
        $this->makeSchedule($provider, $offering);
        $this->makeSchedule($provider, $otherOffering);

        DB::table('doctor_profiles')->where('id', $doctor)->update(['daily_appointment_limit' => 7]);

        $this->actingAs(User::query()->findOrFail($doctorUser));

        return [
            'provider' => $provider,
            'branch' => $branch,
            'doctor' => $doctor,
            'offering' => $offering,
            'other_offering' => $otherOffering,
            'service_name' => (string) DB::table('provider_services')->where('id', $service)->value('name_ar'),
            'other_service_name' => (string) DB::table('provider_services')->where('id', $otherService)->value('name_ar'),
        ];
    }

    private function actingAsGranted(string $providerId, string $capability): void
    {
        $member = $this->makeUser();
        $membership = $this->makeMembership($providerId, $member);
        $this->makeCapabilityGrant($providerId, $membership, $capability);

        $this->actingAs(User::query()->findOrFail($member));
    }

    private function actingAsSupervisor(string $providerId): void
    {
        $supervisor = $this->makeUser();
        $membership = $this->makeMembership($providerId, $supervisor);

        DB::table('provider_role_assignments')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $providerId,
            'membership_id' => $membership,
            'role' => 'provider_supervisor',
            'status' => 'active',
            'starts_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs(User::query()->findOrFail($supervisor));
    }
}
