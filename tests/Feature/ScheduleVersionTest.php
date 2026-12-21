<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Booking\AppointmentHistory;
use App\Booking\BookingService;
use App\Scheduling\Availability;
use App\Scheduling\SlotGenerator;
use App\Services\ProviderCatalogue;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * A slot belongs to one published week of a doctor's schedule.
 *
 * Publishing a new week retires the old one, and the slots generated from a retired week
 * stop being bookable: they are cancelled when the new week is published, the availability
 * list never offers them, and a stale slot id is refused at booking time. Without this a
 * patient books a time the clinic has already stopped working.
 */
final class ScheduleVersionTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_publishing_a_new_week_cancels_the_old_weeks_future_slots(): void
    {
        $context = $this->context();

        $oldSlot = $this->makeSlot($context['provider'], $context['branch'], $context['offering'], 1, now()->addDays(3)->format('Y-m-d').' 09:00:00');
        $this->makeSchedule($context['provider'], $context['offering'], 1);

        $this->publish($context, '14:00', '17:00');

        $this->assertSame('cancelled', (string) DB::table('appointment_slots')->where('id', $oldSlot)->value('status'));
    }

    public function test_a_slot_with_a_patient_on_it_is_not_cancelled_by_a_new_week(): void
    {
        $context = $this->context();

        $startsAt = now()->addDays(4)->format('Y-m-d').' 09:00:00';
        $slot = $this->makeSlot($context['provider'], $context['branch'], $context['offering'], 1, $startsAt);
        $this->makeSchedule($context['provider'], $context['offering'], 1);

        $appointmentId = $this->makeAppointment(
            $context['provider'],
            $context['branch'],
            $context['offering'],
            $context['doctor'],
            $context['patient'],
            $slot,
            $startsAt,
            date('Y-m-d H:i:s', strtotime($startsAt) + 1800),
        );
        $this->makeReservation($context['provider'], $appointmentId, $slot, $context['patient']);

        $this->publish($context, '14:00', '17:00');

        // Cancelling a visit is a decision, not a side effect of republishing a week.
        $this->assertSame('open', (string) DB::table('appointment_slots')->where('id', $slot)->value('status'));
    }

    public function test_availability_only_offers_the_published_week(): void
    {
        $context = $this->context();

        $retired = $this->makeSlot($context['provider'], $context['branch'], $context['offering'], 1, now()->addDays(5)->format('Y-m-d').' 09:00:00');
        $this->makeSchedule($context['provider'], $context['offering'], 1);
        $this->publish($context, '14:00', '17:00');

        // A row left open on a retired version, as a hand edit or an old row could be.
        DB::table('appointment_slots')->where('id', $retired)->update(['status' => 'open']);
        $fresh = $this->makeSlot($context['provider'], $context['branch'], $context['offering'], 2, now()->addDays(5)->format('Y-m-d').' 14:00:00');

        $slots = (new Availability)->forOffering(
            $context['provider'],
            $context['offering'],
            CarbonImmutable::now()->subDay(),
            CarbonImmutable::now()->addDays(10),
        );

        $ids = array_column($slots->toArray(), 'id');

        $this->assertContains($fresh, $ids);
        $this->assertNotContains($retired, $ids);
    }

    public function test_booking_a_retired_weeks_slot_is_refused(): void
    {
        $context = $this->context();

        $stale = $this->makeSlot($context['provider'], $context['branch'], $context['offering'], 1, now()->addDays(6)->format('Y-m-d').' 09:00:00');
        $this->makeSchedule($context['provider'], $context['offering'], 1);
        $this->publish($context, '14:00', '17:00');

        // Even with the row forced back to open, the booking path knows the week is gone.
        DB::table('appointment_slots')->where('id', $stale)->update(['status' => 'open']);

        $result = (app(BookingService::class))->book($context['provider'], $stale, $context['patient'], $context['staff'], (string) Str::uuid(), 'web', AppointmentHistory::PROVIDER);

        $this->assertFalse($result->isSuccess());
        $this->assertSame('slot_not_open', $result->reason);
        $this->assertSame(0, DB::table('appointments')->count());
    }

    /**
     * @param  array<string, string>  $context
     */
    private function publish(array $context, string $start, string $end): void
    {
        $rules = [];

        for ($weekday = 0; $weekday <= 6; $weekday++) {
            $rules[] = ['weekday' => $weekday, 'local_start' => $start, 'local_end' => $end];
        }

        (new ProviderCatalogue(new SlotGenerator))->publishSchedule(
            $context['provider'],
            $context['offering'],
            $context['staff'],
            'Africa/Cairo',
            $rules,
        );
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

        return [
            'provider' => $provider,
            'branch' => $branch,
            'doctor' => $doctor,
            'offering' => $this->makeOffering($provider, $branch, $doctor, $service),
            'patient' => $this->makePatient(),
            'staff' => $this->makeUser(),
        ];
    }
}
