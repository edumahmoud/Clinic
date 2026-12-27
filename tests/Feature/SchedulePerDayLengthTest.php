<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Scheduling\SlotGenerator;
use App\Scheduling\VisitDuration;
use App\Services\ProviderCatalogue;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * A day can be cut at its own length.
 *
 * The rule that says "Wednesday 09:00-17:00" may also say how long a visit is that day.
 * A day that says nothing inherits the doctor's own consultation length, and the length a
 * booking records is the same number the slot was cut to, so the desk never has to explain
 * a 20-minute slot that became a 30-minute visit.
 */
final class SchedulePerDayLengthTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_a_rule_with_its_own_length_cuts_that_day_by_it(): void
    {
        [$provider, $offering, $branch] = $this->offeringWithADoctor(30);

        $version = $this->publish($provider, $offering, [
            // Monday says 20 minutes; Tuesday says nothing and inherits the doctor's 30.
            ['weekday' => 1, 'local_start' => '09:00', 'local_end' => '10:00', 'duration_minutes' => 20],
            ['weekday' => 2, 'local_start' => '09:00', 'local_end' => '10:00'],
        ]);

        // A week that is always ahead of the clock: the generator only writes slots the
        // desk can still sell, so a window built from today would lose its morning the
        // moment the suite runs after nine. The week is fixed, the answer is fixed.
        app(SlotGenerator::class)->generate(
            $provider,
            $offering,
            $version,
            $branch,
            CarbonImmutable::parse('2027-03-01'),
            CarbonImmutable::parse('2027-03-02'),
        );

        $starts = DB::table('appointment_slots')
            ->where('provider_id', $provider)
            ->where('offering_id', $offering)
            ->orderBy('starts_at')
            ->pluck('starts_at')
            ->map(static fn (mixed $value): string => CarbonImmutable::parse((string) $value, 'UTC')
                ->setTimezone('Africa/Cairo')
                ->format('Y-m-d H:i'))
            // Publishing materialises the doctor's whole week for every service he
            // sells, so the offering carries more than these two days. The rule under
            // test is the length of a day, so the answer is read on the two days this
            // test asked the generator for.
            ->filter(static fn (string $at): bool => str_starts_with($at, '2027-03-01')
                || str_starts_with($at, '2027-03-02'))
            ->values()
            ->all();

        // 09:00, 09:20 and 09:40 on Monday; 09:00 and 09:30 on Tuesday.
        $this->assertSame([
            '2027-03-01 09:00',
            '2027-03-01 09:20',
            '2027-03-01 09:40',
            '2027-03-02 09:00',
            '2027-03-02 09:30',
        ], $starts);
    }

    public function test_the_published_rule_keeps_the_length_it_was_given(): void
    {
        [$provider, $offering] = $this->offeringWithADoctor(30);

        $version = $this->publish($provider, $offering, [
            ['weekday' => 1, 'local_start' => '09:00', 'local_end' => '10:00', 'duration_minutes' => 20],
            ['weekday' => 2, 'local_start' => '09:00', 'local_end' => '10:00'],
        ]);

        $scheduleId = (string) DB::table('doctor_schedules')
            ->where('provider_id', $provider)
            ->where('offering_id', $offering)
            ->where('schedule_version', $version)
            ->value('id');

        $this->assertSame(20, (int) DB::table('doctor_schedule_rules')
            ->where('schedule_id', $scheduleId)
            ->where('weekday', 1)
            ->value('duration_minutes'));

        $this->assertNull(DB::table('doctor_schedule_rules')
            ->where('schedule_id', $scheduleId)
            ->where('weekday', 2)
            ->value('duration_minutes'));
    }

    public function test_the_resolution_order_names_its_source(): void
    {
        $doctor = $this->makeDoctorProfile();
        DB::table('doctor_profiles')->where('id', $doctor)->update(['consultation_duration_minutes' => 20]);

        $duration = app(VisitDuration::class);

        // The rule is asked first, and says so.
        $this->assertSame(['minutes' => 15, 'source' => 'rule'], $duration->resolve($doctor, 30, 15));
        // Without a rule, the doctor's own length.
        $this->assertSame(['minutes' => 20, 'source' => 'doctor'], $duration->resolve($doctor, 30));
        // Without a doctor's length, the service's.
        DB::table('doctor_profiles')->where('id', $doctor)->update(['consultation_duration_minutes' => null]);
        $this->assertSame(['minutes' => 45, 'source' => 'service'], $duration->resolve($doctor, 45));
        // With nothing set anywhere, the deployment's default, said as such.
        config(['clinic.default_visit_minutes' => 25]);
        $this->assertSame(['minutes' => 25, 'source' => 'default'], $duration->resolve('', null));
    }

    /**
     * A provider with one branch, one doctor, one service and one offering.
     *
     * @return array{0: string, 1: string, 2: string}
     */
    private function offeringWithADoctor(int $doctorMinutes): array
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $doctor = $this->makeDoctorProfile();
        $service = $this->makeService($provider);

        DB::table('doctor_profiles')->where('id', $doctor)->update(['consultation_duration_minutes' => $doctorMinutes]);

        $offering = $this->makeOffering($provider, $branch, $doctor, $service);

        return [$provider, $offering, $branch];
    }

    /**
     * @param  array<int, array<string, mixed>>  $rules
     */
    private function publish(string $provider, string $offering, array $rules): int
    {
        $before = (int) DB::table('doctor_schedules')
            ->where('provider_id', $provider)
            ->where('offering_id', $offering)
            ->max('schedule_version');

        app(ProviderCatalogue::class)->publishSchedule(
            $provider,
            $offering,
            $this->makeUser(),
            'Africa/Cairo',
            $rules,
        );

        return $before + 1;
    }
}
