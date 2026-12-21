<?php

declare(strict_types=1);

namespace Tests\Concurrency;

use App\Booking\AppointmentHistory;
use App\Booking\BookingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ConcurrencyFixtures;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * Atomic booking against MySQL 8.4.
 *
 * The service locks the doctor guard row for the service date before it writes
 * anything, so two writers for the same doctor and date queue instead of racing.
 * These tests prove the lock is real: a second connection that holds the guard row
 * makes the booking lose cleanly with a conflict result, and the same booking then
 * succeeds once the lock is released.
 */
final class AtomicBookingTest extends TestCase
{
    use ConcurrencyFixtures;
    use RefreshDatabase;
    use TenantFixtures;

    public function test_an_instant_pay_at_clinic_booking_is_confirmed(): void
    {
        $context = $this->context();

        $result = (app(BookingService::class))->book(
            $context['provider'], $context['slot'], $context['patient'], $context['actor'], 'key-1', 'web', AppointmentHistory::PROVIDER);

        $this->assertTrue($result->isSuccess());
        $this->assertSame('confirmed', $result->status);
        $this->assertSame(1, DB::table('appointments')->count());
        $this->assertSame(1, DB::table('doctor_occupancy_blocks')->count());
        $this->assertSame('held', DB::table('appointment_slots')->where('id', $context['slot'])->value('status'));
    }

    public function test_the_same_idempotency_key_returns_the_same_appointment(): void
    {
        $context = $this->context();
        $service = app(BookingService::class);

        $first = $service->book($context['provider'], $context['slot'], $context['patient'], $context['actor'], 'key-1', 'web', AppointmentHistory::PROVIDER);
        $second = $service->book($context['provider'], $context['slot'], $context['patient'], $context['actor'], 'key-1', 'web', AppointmentHistory::PROVIDER);

        $this->assertSame($first->appointmentId, $second->appointmentId);
        $this->assertTrue($second->replayed);
        $this->assertSame(1, DB::table('appointments')->count());
    }

    public function test_the_same_key_with_a_different_payload_is_refused(): void
    {
        $context = $this->context();
        $otherSlot = $this->makeSlot($context['provider'], $context['branch'], $context['offering'], 1, '2027-05-03 09:00:00');
        $service = app(BookingService::class);

        $service->book($context['provider'], $context['slot'], $context['patient'], $context['actor'], 'key-1', 'web', AppointmentHistory::PROVIDER);

        $replay = $service->book($context['provider'], $otherSlot, $context['patient'], $context['actor'], 'key-1', 'web', AppointmentHistory::PROVIDER);

        $this->assertFalse($replay->isSuccess());
        $this->assertSame('conflict', $replay->status);
        $this->assertSame('idempotency_key_reused_with_different_payload', $replay->reason);
        $this->assertSame(1, DB::table('appointments')->count());
    }

    public function test_a_second_booking_for_the_same_slot_is_refused(): void
    {
        $context = $this->context();
        $service = app(BookingService::class);

        $first = $service->book($context['provider'], $context['slot'], $context['patient'], $context['actor'], 'key-1', 'web', AppointmentHistory::PROVIDER);
        $second = $service->book($context['provider'], $context['slot'], $this->makePatient(), $context['actor'], 'key-2', 'web', AppointmentHistory::PROVIDER);

        $this->assertTrue($first->isSuccess());
        $this->assertFalse($second->isSuccess());
        $this->assertSame(409, $second->httpStatus());
        $this->assertSame(1, DB::table('appointments')->count());
    }

    public function test_a_writer_holding_the_guard_row_makes_the_booking_lose_cleanly(): void
    {
        $pdo = $this->secondConnection();
        $seeded = $this->seedCommitted($pdo);

        // A competing transaction holds the guard row for the service date.
        $pdo->beginTransaction();
        $pdo->exec(sprintf(
            "insert into doctor_schedule_guards (doctor_profile_id, service_date, created_at) values (%s, '2027-05-04', now(6))",
            $pdo->quote($seeded['doctor'])
        ));
        $pdo->query(sprintf(
            'select doctor_profile_id from doctor_schedule_guards where doctor_profile_id = %s and service_date = %s for update',
            $pdo->quote($seeded['doctor']),
            $pdo->quote('2027-05-04')
        ))->fetchAll();

        // Fail fast instead of waiting the default 50 seconds.
        DB::statement('set session innodb_lock_wait_timeout = 1');

        $blocked = (app(BookingService::class))->book(
            $seeded['provider'], $seeded['slot'], $seeded['patient'], $seeded['actor'], 'key-guard', 'web', AppointmentHistory::PROVIDER);

        $this->assertFalse($blocked->isSuccess());
        $this->assertSame('conflict', $blocked->status);
        $this->assertSame('lock_wait_timeout', $blocked->reason);
        $this->assertSame(409, $blocked->httpStatus());
        $this->assertSame(0, DB::table('appointments')->count());

        $pdo->rollBack();

        $released = (app(BookingService::class))->book(
            $seeded['provider'], $seeded['slot'], $seeded['patient'], $seeded['actor'], 'key-guard', 'web', AppointmentHistory::PROVIDER);

        $this->assertTrue($released->isSuccess());
        $this->assertSame(1, DB::table('appointments')->count());
    }

    /**
     * @return array{provider: string, branch: string, offering: string, slot: string, patient: string, actor: string}
     */
    private function context(): array
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $service = $this->makeService($provider);
        $doctor = $this->makeDoctorProfile();
        $offering = $this->makeOffering($provider, $branch, $doctor, $service);
        $slot = $this->makeSlot($provider, $branch, $offering, 1, '2027-05-04 09:00:00');

        return [
            'provider' => $provider,
            'branch' => $branch,
            'offering' => $offering,
            'slot' => $slot,
            'patient' => $this->makePatient(),
            'actor' => $this->makeUser(),
        ];
    }
}
