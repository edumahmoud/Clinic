<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Booking\AppointmentHistory;
use App\Booking\BookingService;
use App\Payments\ObligationService;
use App\Scheduling\ScheduleRefused;
use App\Scheduling\SlotOverrides;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * Four ways the system used to accept something it should have refused: a slot the clock
 * had already passed, a payment larger than the visit, a single slot reopened inside a
 * doctor's leave, and a patient who had already arrived being moved to another day.
 */
final class BookingGuardsTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_a_slot_in_the_past_cannot_be_booked(): void
    {
        $context = $this->context();
        $slot = $this->makeSlot($context['provider'], $context['branch'], $context['offering'], 1, now()->subHour()->format('Y-m-d H:i:s'));

        $result = (app(BookingService::class))->book($context['provider'], $slot, $context['patient'], $context['staff'], (string) Str::uuid(), 'web', AppointmentHistory::PROVIDER);

        $this->assertFalse($result->isSuccess());
        $this->assertSame('slot_in_the_past', $result->reason);
        $this->assertSame(0, DB::table('appointments')->count());
    }

    public function test_a_payment_larger_than_what_is_owed_is_refused(): void
    {
        $context = $this->context();
        $slot = $this->makeSlot($context['provider'], $context['branch'], $context['offering'], 1, now()->addDays(2)->format('Y-m-d').' 09:00:00');
        $booking = (app(BookingService::class))->book($context['provider'], $slot, $context['patient'], $context['staff'], (string) Str::uuid(), 'web', AppointmentHistory::PROVIDER);

        $obligation = (string) DB::table('payment_obligations')
            ->where('appointment_id', (string) $booking->appointmentId)
            ->value('id');

        $outcome = app(ObligationService::class)->record(
            $context['provider'],
            $obligation,
            ObligationService::PAYMENT,
            100000,
            'cash',
            $context['staff'],
            'too-much-cash',
        );

        $this->assertFalse($outcome->isSuccess());
        $this->assertSame('payment_exceeds_outstanding', $outcome->reason);
        $this->assertSame(0, DB::table('payment_transactions')->count());
        $this->assertSame('unpaid', (string) DB::table('payment_obligations')->where('id', $obligation)->value('state'));
    }

    public function test_a_slot_cannot_be_reopened_inside_a_leave(): void
    {
        $context = $this->context();
        $date = now()->addDays(3)->toDateString();
        $slot = $this->makeSlot($context['provider'], $context['branch'], $context['offering'], 1, $date.' 09:00:00');

        DB::table('appointment_slots')->where('id', $slot)->update(['status' => 'blocked']);
        DB::table('schedule_exceptions')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $context['provider'],
            'schedule_id' => $context['schedule'],
            'exception_type' => 'leave',
            'starts_at' => $date.' 00:00:00',
            'ends_at' => $date.' 23:00:00',
            'approval_state' => 'approved',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->expectException(ScheduleRefused::class);

        (new SlotOverrides)->update($context['provider'], $slot, 'open', null, null);
    }

    public function test_a_patient_who_has_already_arrived_cannot_be_rescheduled(): void
    {
        $context = $this->context();
        $date = now()->addDays(2)->toDateString();
        $slot = $this->makeSlot($context['provider'], $context['branch'], $context['offering'], 1, $date.' 09:00:00');
        $newSlot = $this->makeSlot($context['provider'], $context['branch'], $context['offering'], 1, $date.' 10:00:00');
        $doctor = (string) DB::table('doctor_service_branches')
            ->where('id', $context['offering'])
            ->value('doctor_profile_id');

        $appointment = $this->makeAppointment(
            $context['provider'],
            $context['branch'],
            $context['offering'],
            $doctor,
            $context['patient'],
            $slot,
            $date.' 09:00:00',
            $date.' 09:30:00',
        );

        DB::table('appointments')->where('id', $appointment)->update(['status' => 'checked_in']);

        $result = (app(BookingService::class))->reschedule(
            $context['provider'],
            $appointment,
            $newSlot,
            $context['staff'],
            AppointmentHistory::PROVIDER,
        );

        // The old appointment stays where it is, checked in, and no future visit is born
        // already checked in.
        $this->assertFalse($result->isSuccess());
        $this->assertSame('appointment_not_reschedulable', $result->reason);
        $this->assertSame('checked_in', (string) DB::table('appointments')->where('id', $appointment)->value('status'));
        $this->assertSame(1, DB::table('appointments')->count());
    }

    public function test_a_visit_after_the_centre_closes_is_refused(): void
    {
        $context = $this->context();
        $this->openFromNineToFive($context['provider']);

        // Nine in the evening, in the branch's own clock, at a centre that shuts at five.
        $slot = $this->makeSlot(
            $context['provider'],
            $context['branch'],
            $context['offering'],
            1,
            $this->inBranchClock(21, 0),
        );

        $result = (app(BookingService::class))->book(
            $context['provider'],
            $slot,
            $context['patient'],
            $context['staff'],
            (string) Str::uuid(),
            'web',
            AppointmentHistory::PROVIDER,
        );

        $this->assertFalse($result->isSuccess());
        $this->assertSame('outside_branch_hours', $result->reason);
        $this->assertSame(0, DB::table('appointments')->count());
    }

    public function test_a_visit_that_would_run_past_closing_time_is_refused(): void
    {
        $context = $this->context();
        $this->openFromNineToFive($context['provider']);

        // A quarter to five is before closing, and a half-hour visit is still in the room
        // at a quarter past five: the door's rule is the whole visit, not its start.
        $slot = $this->makeSlot(
            $context['provider'],
            $context['branch'],
            $context['offering'],
            1,
            $this->inBranchClock(16, 45),
        );

        $result = (app(BookingService::class))->book(
            $context['provider'],
            $slot,
            $context['patient'],
            $context['staff'],
            (string) Str::uuid(),
            'web',
            AppointmentHistory::PROVIDER,
        );

        $this->assertFalse($result->isSuccess());
        $this->assertSame('outside_branch_hours', $result->reason);
        $this->assertSame(0, DB::table('appointments')->count());
    }

    public function test_a_completed_visit_still_holds_the_day(): void
    {
        $context = $this->context();
        $this->openFromNineToFive($context['provider']);

        $service = app(BookingService::class);
        $morning = $this->makeSlot($context['provider'], $context['branch'], $context['offering'], 1, $this->inBranchClock(10, 0));
        $afternoon = $this->makeSlot($context['provider'], $context['branch'], $context['offering'], 1, $this->inBranchClock(12, 0));

        $booked = $service->book($context['provider'], $morning, $context['patient'], $context['staff'], (string) Str::uuid(), 'web', AppointmentHistory::PROVIDER);

        $this->assertTrue($booked->isSuccess());

        // The visit ran and is over. The day it happened on is still his day.
        DB::table('appointments')->where('patient_id', $context['patient'])->update(['status' => 'completed']);

        $again = $service->book($context['provider'], $afternoon, $context['patient'], $context['staff'], (string) Str::uuid(), 'web', AppointmentHistory::PROVIDER);

        $this->assertFalse($again->isSuccess());
        $this->assertSame('already_booked_that_day', $again->reason);
        $this->assertSame(1, DB::table('appointments')->count());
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
        $schedule = $this->makeSchedule($provider, $offering, 1);

        return [
            'provider' => $provider,
            'branch' => $branch,
            'offering' => $offering,
            'schedule' => $schedule,
            'patient' => $this->makePatient(),
            'staff' => $this->makeUser(),
        ];
    }

    /** The centre's week as a centre that opens at nine and shuts at five, every day. */
    private function openFromNineToFive(string $providerId): void
    {
        $week = [];

        foreach (['sat', 'sun', 'mon', 'tue', 'wed', 'thu', 'fri'] as $day) {
            $week[$day] = '09:00-17:00';
        }

        DB::table('providers')->where('id', $providerId)->update(['opening_hours' => json_encode($week)]);
    }

    /**
     * A moment two days out, at that clock in the branch's own day, written the way the
     * slots table keeps it: UTC, without a marker.
     */
    private function inBranchClock(int $hour, int $minute): string
    {
        $day = now()->addDays(2)->format('Y-m-d');

        return CarbonImmutable::parse(
            $day.' '.str_pad((string) $hour, 2, '0', STR_PAD_LEFT).':'.str_pad((string) $minute, 2, '0', STR_PAD_LEFT),
            'Africa/Cairo',
        )->utc()->format('Y-m-d H:i:s');
    }
}
