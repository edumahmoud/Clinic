<?php

declare(strict_types=1);

namespace Tests\Database;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * The booking schema enforces capacity and tenancy on its own: one live claim per
 * slot, one occupancy per appointment, no cross-tenant reference, and no unknown
 * lifecycle state.
 */
final class BookingIntegrityTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_a_slot_cannot_hold_two_live_reservations(): void
    {
        $context = $this->context();
        $slot = $this->makeSlot($context['provider'], $context['branch'], $context['offering'], 1, '2027-02-01 09:00:00');

        $first = $this->makeAppointment(
            $context['provider'], $context['branch'], $context['offering'], $context['doctor'],
            $context['patient'], $slot
        );
        $this->makeReservation($context['provider'], $first, $slot, $context['patient'], 'active_hold');

        $second = $this->makeAppointment(
            $context['provider'], $context['branch'], $context['offering'], $context['doctor'],
            $this->makePatient(), $slot
        );

        $this->expectException(QueryException::class);

        $this->makeReservation($context['provider'], $second, $slot, $this->makePatient(), 'confirmed');
    }

    public function test_a_released_reservation_does_not_block_the_slot(): void
    {
        $context = $this->context();
        $slot = $this->makeSlot($context['provider'], $context['branch'], $context['offering'], 1, '2027-02-02 09:00:00');

        $released = $this->makeAppointment(
            $context['provider'], $context['branch'], $context['offering'], $context['doctor'],
            $context['patient'], $slot, '2027-02-02 09:00:00', '2027-02-02 09:30:00'
        );
        $this->makeReservation($context['provider'], $released, $slot, $context['patient'], 'released');

        $live = $this->makeAppointment(
            $context['provider'], $context['branch'], $context['offering'], $context['doctor'],
            $this->makePatient(), $slot, '2027-02-02 09:00:00', '2027-02-02 09:30:00'
        );
        $this->makeReservation($context['provider'], $live, $slot, $this->makePatient(), 'active_hold');

        $this->assertSame(2, DB::table('appointment_reservations')->count());
    }

    public function test_a_hold_without_an_expiry_is_refused(): void
    {
        $context = $this->context();
        $slot = $this->makeSlot($context['provider'], $context['branch'], $context['offering'], 1, '2027-02-03 09:00:00');
        $appointment = $this->makeAppointment(
            $context['provider'], $context['branch'], $context['offering'], $context['doctor'],
            $context['patient'], $slot, '2027-02-03 09:00:00', '2027-02-03 09:30:00'
        );

        $this->expectException(QueryException::class);

        DB::table('appointment_reservations')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $context['provider'],
            'appointment_id' => $appointment,
            'slot_id' => $slot,
            'patient_id' => $context['patient'],
            'state' => 'active_hold',
            'expires_at' => null,
        ]);
    }

    public function test_an_appointment_cannot_use_another_tenants_branch(): void
    {
        $context = $this->context();
        $otherProvider = $this->makeProvider();
        $otherBranch = $this->makeBranch($otherProvider, 'OTHER');

        $this->expectException(QueryException::class);

        $this->makeAppointment(
            $context['provider'], $otherBranch, $context['offering'], $context['doctor'],
            $context['patient'], null
        );
    }

    public function test_an_unknown_appointment_status_is_refused(): void
    {
        $context = $this->context();

        $this->expectException(QueryException::class);

        DB::table('appointments')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $context['provider'],
            'branch_id' => $context['branch'],
            'patient_id' => $context['patient'],
            'doctor_profile_id' => $context['doctor'],
            'offering_id' => $context['offering'],
            'booking_mode' => 'instant',
            'booking_channel' => 'web',
            'starts_at' => '2027-02-04 09:00:00',
            'ends_at' => '2027-02-04 09:30:00',
            'duration_minutes' => 30,
            'price_minor' => 25000,
            'currency' => 'EGP',
            'status' => 'booked',
        ]);
    }

    public function test_an_appointment_cannot_have_two_occupancy_blocks(): void
    {
        $context = $this->context();
        $appointment = $this->makeAppointment(
            $context['provider'], $context['branch'], $context['offering'], $context['doctor'],
            $context['patient'], null
        );

        $this->makeOccupancy($context['provider'], $context['doctor'], $appointment);

        $this->expectException(QueryException::class);

        $this->makeOccupancy($context['provider'], $context['doctor'], $appointment);
    }

    public function test_a_patient_row_can_exist_without_a_login(): void
    {
        $patient = $this->makePatient();

        $this->assertSame(1, DB::table('patients')->where('id', $patient)->count());
        $this->assertNull(DB::table('patients')->where('id', $patient)->value('user_id'));
    }

    /**
     * @return array{provider: string, branch: string, offering: string, doctor: string, patient: string}
     */
    private function context(): array
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $service = $this->makeService($provider);
        $doctor = $this->makeDoctorProfile();
        $offering = $this->makeOffering($provider, $branch, $doctor, $service);

        return [
            'provider' => $provider,
            'branch' => $branch,
            'offering' => $offering,
            'doctor' => $doctor,
            'patient' => $this->makePatient(),
        ];
    }
}
