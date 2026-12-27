<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Scheduling\WithdrawnWeekSlots;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * A slot left on sale by a week nobody publishes any more.
 *
 * It is invisible to every patient - availability reads the published version - and it
 * is still a row the centre counts, so the sweep closes it. What somebody is standing on
 * stays: a booked slot and a live hold are not on sale to lose.
 */
final class WithdrawnWeekSlotsTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_a_slot_of_a_withdrawn_week_is_closed_and_a_published_one_is_not(): void
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $doctor = $this->makeDoctorProfile();
        $this->makeAffiliation($provider, $doctor, $branch);
        $offering = $this->makeOffering($provider, $branch, $doctor, $this->makeService($provider));

        $withdrawnWeek = $this->makeSchedule($provider, $offering, 1);
        $this->makeSchedule($provider, $offering, 2);

        $future = CarbonImmutable::now('UTC')->addDays(3)->setTime(9, 0);
        $stale = $this->makeSlot($provider, $branch, $offering, 1, $future->format('Y-m-d H:i:s'));
        $current = $this->makeSlot($provider, $branch, $offering, 2, $future->copy()->addHour()->format('Y-m-d H:i:s'));
        $held = $this->makeSlot($provider, $branch, $offering, 1, $future->copy()->addHours(2)->format('Y-m-d H:i:s'));

        DB::table('doctor_schedules')->where('id', $withdrawnWeek)->update(['status' => 'retired']);

        // Somebody is standing on the third slot of the withdrawn week.
        $patient = $this->makePatient();
        $appointment = $this->makeAppointment($provider, $branch, $offering, $doctor, $patient, $held, $future->copy()->addHours(2)->format('Y-m-d H:i:s'));
        $this->makeReservation($provider, $appointment, $held, $patient, 'confirmed');

        $result = (new WithdrawnWeekSlots())->close();

        $this->assertSame(1, $result['closed']);
        $this->assertSame('cancelled', DB::table('appointment_slots')->where('id', $stale)->value('status'));
        $this->assertSame('open', DB::table('appointment_slots')->where('id', $current)->value('status'));
        $this->assertSame('open', DB::table('appointment_slots')->where('id', $held)->value('status'), 'a held slot is not on sale to lose');
        $this->assertSame(1, DB::table('provider_audit_log')->where('action', 'slots.withdrawn')->count());

        // Safe to run again: nothing left to close.
        $this->assertSame(0, (new WithdrawnWeekSlots())->close()['closed']);
    }
}
