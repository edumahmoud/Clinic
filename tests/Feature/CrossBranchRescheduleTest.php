<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Booking\AppointmentHistory;
use App\Booking\BookingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * Moving an appointment to another branch.
 *
 * The destination slot owns the branch and the time. Each end of the move belongs to
 * the calendar day of the branch it happens in, so a move that crosses midnight
 * between two timezones must hold both guard days - the one it leaves and the one
 * it enters.
 */
final class CrossBranchRescheduleTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_a_move_between_branches_takes_the_destination_branch_and_its_own_day(): void
    {
        $provider = $this->makeProvider();
        $cairo = $this->makeBranch($provider, 'CAI');
        $dubai = $this->makeBranch($provider, 'DXB');
        DB::table('branches')->where('id', $cairo)->update(['timezone' => 'Africa/Cairo']);
        DB::table('branches')->where('id', $dubai)->update(['timezone' => 'Asia/Dubai']);

        $service = $this->makeService($provider);
        $doctor = $this->makeDoctorProfile();
        $cairoOffering = $this->makeOffering($provider, $cairo, $doctor, $service);
        $dubaiOffering = $this->makeOffering($provider, $dubai, $doctor, $service);
        DB::table('doctor_service_branches')->where('id', $dubaiOffering)->update(['price_minor' => 40000]);

        // 23:30 on 1 November in Cairo (UTC+2), 00:30 on 2 November in Dubai (UTC+4).
        $cairoSlot = $this->makeSlot($provider, $cairo, $cairoOffering, 1, '2027-11-01 21:30:00');
        $dubaiSlot = $this->makeSlot($provider, $dubai, $dubaiOffering, 1, '2027-11-01 20:30:00');

        $patient = $this->makePatient();
        $actor = $this->makeUser();

        $booked = (app(BookingService::class))->book($provider, $cairoSlot, $patient, $actor, (string) Str::uuid(), 'web', AppointmentHistory::PROVIDER);
        $this->assertTrue($booked->isSuccess());

        $appointmentId = (string) $booked->appointmentId;

        $moved = (app(BookingService::class))->reschedule($provider, $appointmentId, $dubaiSlot, $actor, 'provider');

        $this->assertTrue($moved->isSuccess(), 'reschedule refused: '.$moved->reason);
        // The same visit, moved: it is the row the patient booked, at the new branch.
        $this->assertSame($appointmentId, (string) $moved->appointmentId);

        $new = (array) DB::table('appointments')->where('id', $appointmentId)->first();

        $this->assertSame($dubai, $new['branch_id']);
        $this->assertSame($dubaiOffering, $new['offering_id']);
        // The column keeps microseconds; the instant is what matters.
        $this->assertSame('2027-11-01 20:30:00', substr((string) $new['starts_at'], 0, 19));

        // Guard rows are UTC dates now, so the move holds the date of each end of the
        // interval it enters and leaves. The branch timezone decides the day for the
        // daily limit, not for the lock.
        $this->assertTrue($this->guardExists($doctor, '2027-11-01'), 'the UTC date of the move was not held');

        // A different service at a different branch is a different amount: the old
        // obligation is voided and a new one opened, both on this same visit.
        $this->assertSame(1, DB::table('payment_obligations')->where('appointment_id', $appointmentId)->where('state', 'void')->count());
        $this->assertSame(
            40000,
            (int) DB::table('payment_obligations')->where('appointment_id', $appointmentId)->where('state', '!=', 'void')->value('amount_minor')
        );
    }

    public function test_a_move_into_a_slot_whose_offering_belongs_to_another_branch_is_refused(): void
    {
        $provider = $this->makeProvider();
        $cairo = $this->makeBranch($provider, 'CAI');
        $dubai = $this->makeBranch($provider, 'DXB');
        DB::table('branches')->where('id', $dubai)->update(['timezone' => 'Asia/Dubai']);

        $service = $this->makeService($provider);
        $doctor = $this->makeDoctorProfile();
        $cairoOffering = $this->makeOffering($provider, $cairo, $doctor, $service);

        $cairoSlot = $this->makeSlot($provider, $cairo, $cairoOffering, 1, '2027-12-01 09:00:00');
        // A slot in Dubai pointing at an offering that belongs to Cairo: the row is
        // inconsistent, and a move into it would write a branch the offering does not sell.
        $inconsistent = $this->makeSlot($provider, $dubai, $cairoOffering, 1, '2027-12-02 09:00:00');

        $patient = $this->makePatient();
        $actor = $this->makeUser();
        $booked = (app(BookingService::class))->book($provider, $cairoSlot, $patient, $actor, (string) Str::uuid(), 'web', AppointmentHistory::PROVIDER);

        $moved = (app(BookingService::class))->reschedule($provider, (string) $booked->appointmentId, $inconsistent, $actor, 'provider');

        $this->assertFalse($moved->isSuccess());
        $this->assertSame('slot_offering_branch_mismatch', $moved->reason);
        $this->assertSame(409, $moved->httpStatus());
        $this->assertSame(1, DB::table('appointments')->count());
    }

    private function guardExists(string $doctorId, string $date): bool
    {
        return DB::table('doctor_schedule_guards')
            ->where('doctor_profile_id', $doctorId)
            ->where('service_date', $date)
            ->exists();
    }
}
