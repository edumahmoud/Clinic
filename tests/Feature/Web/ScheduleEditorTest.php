<?php

declare(strict_types=1);

namespace Tests\Feature\Web;

use App\Livewire\ScheduleEditor;
use App\Models\User;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * The schedule screen publishes through ProviderCatalogue and takes days off through
 * ScheduleLeaves, so a week it publishes is a week the marketplace can sell, and a day
 * off it records cannot strand a patient.
 */
final class ScheduleEditorTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_publishing_a_week_opens_the_slots_it_describes(): void
    {
        $context = $this->context();

        Livewire::test(ScheduleEditor::class, ['provider' => $context['provider'], 'offering' => $context['offering']])
            ->set('rules.1.open', true)
            ->set('rules.1.start', '09:00')
            ->set('rules.1.end', '12:00')
            ->set('rules.1.break_start', '10:00')
            ->set('rules.1.break_end', '10:30')
            ->call('publish')
            ->assertSee(__('app.schedule.published'));

        $schedule = (array) DB::table('doctor_schedules')
            ->where('provider_id', $context['provider'])
            ->where('offering_id', $context['offering'])
            ->where('status', 'published')
            ->first();

        $this->assertNotEmpty($schedule);
        $this->assertSame(1, (int) $schedule['schedule_version']);

        $starts = DB::table('appointment_slots')
            ->where('provider_id', $context['provider'])
            ->pluck('starts_at')
            ->map(static fn (mixed $value): string => CarbonImmutable::parse((string) $value, 'UTC')
                ->setTimezone('Africa/Cairo')
                ->format('H:i'))
            ->unique()
            ->values()
            ->all();

        // 09:00 and 09:30 are before the break, 10:30 and 11:00 are after it: the break
        // is a hole in the week, so the slot that would start inside it is not generated.
        $this->assertContains('09:00', $starts);
        $this->assertContains('09:30', $starts);
        $this->assertNotContains('10:00', $starts);
        $this->assertContains('10:30', $starts);
        $this->assertContains('11:00', $starts);
    }

    public function test_a_day_off_over_a_booked_patient_is_refused(): void
    {
        $context = $this->context();
        $this->makeSchedule($context['provider'], $context['offering'], 1);

        $date = CarbonImmutable::now('Africa/Cairo')->addDays(2)->toDateString();
        $start = CarbonImmutable::parse($date.' 09:00:00', 'Africa/Cairo');
        $slot = $this->makeSlot($context['provider'], $context['branch'], $context['offering'], 1, $start->utc()->toDateTimeString());

        $this->makeAppointment(
            $context['provider'],
            $context['branch'],
            $context['offering'],
            $context['doctor'],
            $context['patient'],
            $slot,
            $start->utc()->toDateTimeString(),
            $start->addMinutes(30)->utc()->toDateTimeString(),
        );

        Livewire::test(ScheduleEditor::class, ['provider' => $context['provider'], 'offering' => $context['offering']])
            ->set('leaveDate', $date)
            ->call('addLeave')
            ->assertSee(__('app.schedule.refusals.leave_would_strand_appointments'));

        $this->assertSame(0, DB::table('schedule_exceptions')->count());
    }

    public function test_the_form_opens_on_the_week_that_is_published_now(): void
    {
        $context = $this->context();
        $scheduleId = $this->makeSchedule($context['provider'], $context['offering']);
        $this->rule($context['provider'], $scheduleId, 1, '09:00', '12:00');
        $this->rule($context['provider'], $scheduleId, 3, '14:00', '18:00');

        Livewire::test(ScheduleEditor::class, ['provider' => $context['provider'], 'offering' => $context['offering']])
            ->assertSet('rules.1.open', true)
            ->assertSet('rules.1.start', '09:00')
            ->assertSet('rules.1.end', '12:00')
            ->assertSet('rules.3.open', true)
            ->assertSet('rules.3.start', '14:00')
            // A day the week never opened is still closed in the form.
            ->assertSet('rules.0.open', false)
            ->assertSee(__('app.schedule.no_changes'));
    }

    public function test_saving_after_opening_keeps_the_week_instead_of_emptying_it(): void
    {
        $context = $this->context();
        $scheduleId = $this->makeSchedule($context['provider'], $context['offering']);
        $this->rule($context['provider'], $scheduleId, 1, '09:00', '12:00');
        $this->rule($context['provider'], $scheduleId, 3, '14:00', '18:00');

        // Opened and published without touching a field: the same week goes back out,
        // instead of the empty form the screen used to start from.
        Livewire::test(ScheduleEditor::class, ['provider' => $context['provider'], 'offering' => $context['offering']])
            ->call('publish')
            ->assertSee(__('app.schedule.published'));

        $version = (int) DB::table('doctor_schedules')
            ->where('provider_id', $context['provider'])
            ->where('offering_id', $context['offering'])
            ->where('status', 'published')
            ->max('schedule_version');

        $this->assertSame(2, $version);

        $rules = DB::table('doctor_schedule_rules as r')
            ->join('doctor_schedules as s', function ($join) use ($context): void {
                $join->on('s.id', '=', 'r.schedule_id')->where('s.provider_id', '=', $context['provider']);
            })
            ->where('r.provider_id', $context['provider'])
            ->where('s.offering_id', $context['offering'])
            ->where('s.status', 'published')
            ->orderBy('r.weekday')
            ->get(['r.weekday', 'r.local_start', 'r.local_end']);

        $this->assertSame(2, $rules->count());
        $this->assertSame('1', (string) $rules[0]->weekday);
        $this->assertSame('09:00:00', (string) $rules[0]->local_start);
        $this->assertSame('3', (string) $rules[1]->weekday);
        $this->assertSame('18:00:00', (string) $rules[1]->local_end);
    }

    private function rule(string $providerId, string $scheduleId, int $weekday, string $start, string $end): void
    {
        DB::table('doctor_schedule_rules')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $providerId,
            'schedule_id' => $scheduleId,
            'weekday' => $weekday,
            'local_start' => $start,
            'local_end' => $end,
            'break_start' => null,
            'break_end' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_the_whole_doctor_press_publishes_the_same_week_to_the_other_offerings(): void
    {
        $context = $this->context();
        $second = $this->makeService($context['provider'], 'FOLLOWUP');
        $sibling = $this->makeOffering($context['provider'], $context['branch'], $context['doctor'], $second);

        Livewire::test(ScheduleEditor::class, ['provider' => $context['provider'], 'offering' => $context['offering']])
            ->set('rules.1.open', true)
            ->set('rules.1.start', '09:00')
            ->set('rules.1.end', '12:00')
            ->set('applyToAll', true)
            ->call('publish')
            ->assertSee(__('app.schedule.applied_to_others', [
                'count' => Display::number(1),
                'skipped' => Display::number(0),
                'refused' => Display::number(0),
            ]));

        foreach ([$context['offering'], $sibling] as $offeringId) {
            $this->assertSame(1, DB::table('doctor_schedules')
                ->where('provider_id', $context['provider'])
                ->where('offering_id', $offeringId)
                ->where('status', 'published')
                ->count(), 'The week was not published for '.$offeringId);

            $this->assertGreaterThan(0, DB::table('appointment_slots')
                ->where('provider_id', $context['provider'])
                ->where('offering_id', $offeringId)
                ->count(), 'No slots were opened for '.$offeringId);
        }
    }

    public function test_a_week_that_is_already_published_is_skipped_not_overwritten(): void
    {
        $context = $this->context();
        $second = $this->makeService($context['provider'], 'FOLLOWUP');
        $sibling = $this->makeOffering($context['provider'], $context['branch'], $context['doctor'], $second);

        // The sibling already carries a week somebody decided on.
        $this->makeSchedule($context['provider'], $sibling);

        Livewire::test(ScheduleEditor::class, ['provider' => $context['provider'], 'offering' => $context['offering']])
            ->set('rules.1.open', true)
            ->set('rules.1.start', '09:00')
            ->set('rules.1.end', '12:00')
            ->set('applyToAll', true)
            ->call('publish')
            ->assertSee(__('app.schedule.applied_to_others', [
                'count' => Display::number(0),
                'skipped' => Display::number(1),
                'refused' => Display::number(0),
            ]));

        $this->assertSame(1, (int) DB::table('doctor_schedules')
            ->where('provider_id', $context['provider'])
            ->where('offering_id', $sibling)
            ->where('status', 'published')
            ->max('schedule_version'));
    }

    /**
     * @return array<string, string>
     */
    private function context(): array
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $service = $this->makeService($provider);
        $doctor = $this->makeDoctorProfile();
        $offering = $this->makeOffering($provider, $branch, $doctor, $service);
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

        $this->actingAs(User::query()->findOrFail($supervisor));

        return [
            'provider' => $provider,
            'branch' => $branch,
            'offering' => $offering,
            'doctor' => $doctor,
            'patient' => $this->makePatient(),
        ];
    }
}
