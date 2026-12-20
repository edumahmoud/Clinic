<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Booking\BookingService;
use App\Scheduling\SlotGenerator;
use App\Scheduling\VisitDuration;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * A doctor's Wednesday can be cut differently from their Monday.
 *
 * The day's own rule names the length; when it does not, the doctor's, the offering's and
 * the deployment's are consulted in that order, and the answer says which one spoke. The
 * slots a day holds are cut to that length, and a visit booked into one records the same.
 */
final class SchedulePerDayLengthTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_the_rule_answers_before_the_doctor_and_says_so(): void
    {
        $durations = app(VisitDuration::class);

        $this->assertSame(['minutes' => 60, 'source' => VisitDuration::FROM_RULE], $durations->resolve('', 45, 60));
        $this->assertSame(['minutes' => 45, 'source' => VisitDuration::FROM_OFFERING], $durations->resolve('', 45, null));
        $this->assertSame(['minutes' => 30, 'source' => VisitDuration::FROM_DEFAULT], $durations->resolve('', null, null));
    }

    public function test_each_day_is_cut_at_its_own_length(): void
    {
        $context = $this->context();

        // Monday 09:00-11:00 in half hours, Wednesday 09:00-11:00 in hours.
        DB::table('doctor_schedule_rules')->where('weekday', 1)->update(['duration_minutes' => 30]);
        DB::table('doctor_schedule_rules')->where('weekday', 3)->update(['duration_minutes' => 60]);

        $generator = app(SlotGenerator::class);

        $generator->generate(
            $context['provider'],
            $context['offering'],
            1,
            $context['branch'],
            CarbonImmutable::parse($context['monday'], 'Africa/Cairo'),
            CarbonImmutable::parse($context['monday'], 'Africa/Cairo'),
        );

        $generator->generate(
            $context['provider'],
            $context['offering'],
            1,
            $context['branch'],
            CarbonImmutable::parse($context['wednesday'], 'Africa/Cairo'),
            CarbonImmutable::parse($context['wednesday'], 'Africa/Cairo'),
        );

        $this->assertSame(4, DB::table('appointment_slots')->whereDate('starts_at', $context['monday'])->count());
        $this->assertSame(2, DB::table('appointment_slots')->whereDate('starts_at', $context['wednesday'])->count());
    }

    public function test_a_visit_records_the_length_of_the_day_it_was_booked_on(): void
    {
        $context = $this->context();

        DB::table('doctor_schedule_rules')->where('weekday', 3)->update(['duration_minutes' => 60]);

        app(SlotGenerator::class)->generate(
            $context['provider'],
            $context['offering'],
            1,
            $context['branch'],
            CarbonImmutable::parse($context['wednesday'], 'Africa/Cairo'),
            CarbonImmutable::parse($context['wednesday'], 'Africa/Cairo'),
        );

        $slot = DB::table('appointment_slots')
            ->where('provider_id', $context['provider'])
            ->where('offering_id', $context['offering'])
            ->whereDate('starts_at', $context['wednesday'])
            ->orderBy('starts_at')
            ->value('id');

        $this->assertIsString($slot);

        $result = app(BookingService::class)->book(
            $context['provider'],
            (string) $slot,
            $context['patient'],
            $context['patient_user'],
            'per-day-length',
        );

        $this->assertTrue($result->isSuccess());
        $this->assertSame(60, (int) DB::table('appointments')->where('id', $result->appointmentId)->value('duration_minutes'));
    }

    /**
     * @return array<string, string>
     */
    private function context(): array
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $service = $this->makeService($provider);
        $doctorUser = $this->makeUser();
        $doctor = $this->makeDoctorProfile($doctorUser);
        $offering = $this->makeOffering($provider, $branch, $doctor, $service);
        $schedule = $this->makeSchedule($provider, $offering, 1);

        DB::table('doctor_schedule_rules')
            ->where('provider_id', $provider)
            ->where('schedule_id', $schedule)
            ->whereIn('weekday', [1, 3])
            ->delete();

        foreach ([1, 3] as $weekday) {
            DB::table('doctor_schedule_rules')->insert([
                'id' => (string) Str::uuid(),
                'provider_id' => $provider,
                'schedule_id' => $schedule,
                'weekday' => $weekday,
                'local_start' => '09:00:00',
                'local_end' => '11:00:00',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $monday = CarbonImmutable::now('Africa/Cairo')->next('Monday')->toDateString();
        $wednesday = CarbonImmutable::now('Africa/Cairo')->next('Wednesday')->toDateString();

        $patientUser = $this->makeUser();
        $patient = $this->makePatient($patientUser);

        return [
            'provider' => $provider,
            'branch' => $branch,
            'offering' => $offering,
            'doctor' => $doctor,
            'monday' => $monday,
            'wednesday' => $wednesday,
            'patient' => $patient,
            'patient_user' => $patientUser,
        ];
    }
}
