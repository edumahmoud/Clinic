<?php

declare(strict_types=1);

namespace Tests\Database;

use App\Scheduling\Availability;
use App\Scheduling\SlotGenerator;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * Slot generation and availability, on the real schema.
 *
 * The schedule is expressed in the branch timezone and stored in UTC, so these
 * tests check both the arithmetic and the daylight-saving boundary.
 */
final class SlotGenerationTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-18 09:00:00', 'UTC'));
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    public function test_a_full_day_is_generated_from_the_weekly_rule(): void
    {
        $context = $this->context(weekday: 1, start: '09:00:00', end: '11:00:00');

        $written = (new SlotGenerator)->generate(
            $context['provider'],
            $context['offering'],
            1,
            $context['branch'],
            CarbonImmutable::parse('2027-03-01', 'Africa/Cairo'),
            CarbonImmutable::parse('2027-03-01', 'Africa/Cairo')
        );

        $this->assertSame(4, $written);
        $this->assertSame(4, DB::table('appointment_slots')->count());

        $first = DB::table('appointment_slots')->orderBy('starts_at')->first();
        // 09:00 Africa/Cairo in March is UTC+2.
        $this->assertSame('2027-03-01 07:00:00', substr((string) ((array) $first)['starts_at'], 0, 19));
    }

    public function test_a_leave_exception_removes_the_day(): void
    {
        $context = $this->context(weekday: 1, start: '09:00:00', end: '11:00:00');

        DB::table('schedule_exceptions')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $context['provider'],
            'schedule_id' => $context['schedule'],
            'exception_type' => 'leave',
            'starts_at' => '2027-03-01 00:00:00',
            'ends_at' => '2027-03-02 00:00:00',
            'approval_state' => 'approved',
        ]);

        $written = (new SlotGenerator)->generate(
            $context['provider'],
            $context['offering'],
            1,
            $context['branch'],
            CarbonImmutable::parse('2027-03-01', 'Africa/Cairo'),
            CarbonImmutable::parse('2027-03-01', 'Africa/Cairo')
        );

        $this->assertSame(0, $written);
        $this->assertSame(0, DB::table('appointment_slots')->count());
    }

    public function test_an_occupancy_block_removes_the_overlapping_hour(): void
    {
        $context = $this->context(weekday: 1, start: '09:00:00', end: '11:00:00');

        $patient = $this->makePatient();
        $appointment = $this->makeAppointment(
            $context['provider'], $context['branch'], $context['offering'], $context['doctor'],
            $patient, null, '2027-03-01 07:00:00', '2027-03-01 08:00:00'
        );
        $this->makeOccupancy(
            $context['provider'], $context['doctor'], $appointment,
            '2027-03-01 07:00:00', '2027-03-01 08:00:00'
        );

        $written = (new SlotGenerator)->generate(
            $context['provider'],
            $context['offering'],
            1,
            $context['branch'],
            CarbonImmutable::parse('2027-03-01', 'Africa/Cairo'),
            CarbonImmutable::parse('2027-03-01', 'Africa/Cairo')
        );

        $this->assertSame(2, $written);

        $starts = DB::table('appointment_slots')->orderBy('starts_at')->pluck('starts_at')->all();
        $this->assertSame(
            ['2027-03-01 08:00:00', '2027-03-01 08:30:00'],
            array_map(static fn (mixed $value): string => substr((string) $value, 0, 19), $starts)
        );
    }

    public function test_running_generation_twice_does_not_duplicate_slots(): void
    {
        $context = $this->context(weekday: 1, start: '09:00:00', end: '11:00:00');

        $generator = new SlotGenerator;
        $from = CarbonImmutable::parse('2027-03-01', 'Africa/Cairo');
        $to = CarbonImmutable::parse('2027-03-01', 'Africa/Cairo');

        $generator->generate($context['provider'], $context['offering'], 1, $context['branch'], $from, $to);
        $generator->generate($context['provider'], $context['offering'], 1, $context['branch'], $from, $to);

        $this->assertSame(4, DB::table('appointment_slots')->count());
    }

    public function test_a_slot_with_a_live_reservation_is_not_offered(): void
    {
        $context = $this->context(weekday: 1, start: '09:00:00', end: '11:00:00');

        (new SlotGenerator)->generate(
            $context['provider'], $context['offering'], 1, $context['branch'],
            CarbonImmutable::parse('2027-03-01', 'Africa/Cairo'),
            CarbonImmutable::parse('2027-03-01', 'Africa/Cairo')
        );

        $slot = DB::table('appointment_slots')->orderBy('starts_at')->first();
        /** @var array<string, mixed> $slotRow */
        $slotRow = (array) $slot;

        $appointment = $this->makeAppointment(
            $context['provider'], $context['branch'], $context['offering'], $context['doctor'],
            $context['patient'], (string) $slotRow['id'], (string) $slotRow['starts_at'], (string) $slotRow['ends_at']
        );
        $this->makeReservation(
            $context['provider'], $appointment, (string) $slotRow['id'], $context['patient'], 'active_hold'
        );

        $available = (new Availability)->forOffering(
            $context['provider'],
            $context['offering'],
            CarbonImmutable::parse('2027-03-01 00:00:00', 'UTC'),
            CarbonImmutable::parse('2027-03-02 00:00:00', 'UTC')
        );

        $this->assertCount(3, $available);
        $this->assertNotContains((string) $slotRow['id'], $available->pluck('id')->all());
    }

    public function test_a_slot_keeps_its_local_time_across_the_dst_change(): void
    {
        // Egypt starts daylight saving on the last Friday of April at 00:00.
        $winter = $this->context(weekday: 1, start: '09:00:00', end: '10:00:00');
        $summer = $this->context(weekday: 5, start: '09:00:00', end: '10:00:00');

        $generator = new SlotGenerator;

        $generator->generate(
            $winter['provider'], $winter['offering'], 1, $winter['branch'],
            CarbonImmutable::parse('2027-03-01', 'Africa/Cairo'),
            CarbonImmutable::parse('2027-03-01', 'Africa/Cairo')
        );
        $generator->generate(
            $summer['provider'], $summer['offering'], 1, $summer['branch'],
            CarbonImmutable::parse('2027-04-30', 'Africa/Cairo'),
            CarbonImmutable::parse('2027-04-30', 'Africa/Cairo')
        );

        $winterStart = substr((string) DB::table('appointment_slots')
            ->where('provider_id', $winter['provider'])
            ->value('starts_at'), 0, 19);
        $summerStart = substr((string) DB::table('appointment_slots')
            ->where('provider_id', $summer['provider'])
            ->value('starts_at'), 0, 19);

        // Same local 09:00, different UTC instant: UTC+2 in March, UTC+3 in summer.
        $this->assertSame('2027-03-01 07:00:00', $winterStart);
        $this->assertSame('2027-04-30 06:00:00', $summerStart);

        $localWinter = CarbonImmutable::parse($winterStart, 'UTC')->setTimezone('Africa/Cairo');
        $localSummer = CarbonImmutable::parse($summerStart, 'UTC')->setTimezone('Africa/Cairo');

        $this->assertSame('09:00', $localWinter->format('H:i'));
        $this->assertSame('09:00', $localSummer->format('H:i'));
    }

    /**
     * @return array{provider: string, branch: string, offering: string, doctor: string, patient: string, schedule: string}
     */
    private function context(int $weekday, string $start, string $end): array
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $service = $this->makeService($provider);
        $doctor = $this->makeDoctorProfile();
        $offering = $this->makeOffering($provider, $branch, $doctor, $service);
        $schedule = $this->makeSchedule($provider, $offering);

        DB::table('doctor_schedule_rules')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $provider,
            'schedule_id' => $schedule,
            'weekday' => $weekday,
            'local_start' => $start,
            'local_end' => $end,
        ]);

        return [
            'provider' => $provider,
            'branch' => $branch,
            'offering' => $offering,
            'doctor' => $doctor,
            'patient' => $this->makePatient(),
            'schedule' => $schedule,
        ];
    }
}
