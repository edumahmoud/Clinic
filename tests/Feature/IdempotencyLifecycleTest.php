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
 * An idempotency key is a promise with a lifetime.
 *
 * While the record is alive the same key replays the same answer. Once it expires the
 * key is free again: the old record must not block a new booking, and housekeeping
 * removes it. A retry that arrives while its own first attempt is still committing reads
 * no record yet, meets the reservation that attempt created, and has to replay rather
 * than answer 409 for a booking that exists.
 */
final class IdempotencyLifecycleTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_a_live_key_replays_the_first_result(): void
    {
        $context = $this->context();
        $service = app(BookingService::class);

        $first = $service->book($context['provider'], $context['slot'], $context['patient'], $context['actor'], 'key-live', 'web', AppointmentHistory::PROVIDER);
        $second = $service->book($context['provider'], $context['slot'], $context['patient'], $context['actor'], 'key-live', 'web', AppointmentHistory::PROVIDER);

        $this->assertTrue($first->isSuccess());
        $this->assertTrue($second->replayed);
        $this->assertSame($first->appointmentId, $second->appointmentId);
        $this->assertSame(1, DB::table('appointments')->count());
    }

    public function test_an_expired_key_can_be_used_again(): void
    {
        $context = $this->context();
        $service = app(BookingService::class);

        $first = $service->book($context['provider'], $context['slot'], $context['patient'], $context['actor'], 'key-expired', 'web', AppointmentHistory::PROVIDER);
        $this->assertTrue($first->isSuccess());

        // The window closes.
        DB::table('booking_idempotency_records')->update(['expires_at' => now()->subMinute()]);

        $otherSlot = $this->makeSlot($context['provider'], $context['branch'], $context['offering'], 1, '2027-11-11 09:00:00');
        $second = $service->book($context['provider'], $otherSlot, $context['patient'], $context['actor'], 'key-expired', 'web', AppointmentHistory::PROVIDER);

        // Not a replay: a new booking, and the dead record was replaced rather than
        // blocking the insert on the unique key.
        $this->assertTrue($second->isSuccess());
        $this->assertFalse($second->replayed);
        $this->assertNotSame($first->appointmentId, $second->appointmentId);
        $this->assertSame(2, DB::table('appointments')->count());
        $this->assertSame(1, DB::table('booking_idempotency_records')->count());
        $this->assertSame(
            (string) $second->appointmentId,
            (string) DB::table('booking_idempotency_records')->value('result_reference')
        );
    }

    public function test_the_prune_command_removes_expired_records_only(): void
    {
        $context = $this->context();
        (app(BookingService::class))->book($context['provider'], $context['slot'], $context['patient'], $context['actor'], 'key-old', 'web', AppointmentHistory::PROVIDER);

        DB::table('booking_idempotency_records')->update(['expires_at' => now()->subDay()]);

        $this->artisan('idempotency:prune')
            ->expectsOutputToContain('Deleted 1 expired idempotency records.')
            ->assertSuccessful();

        $this->assertSame(0, DB::table('booking_idempotency_records')->count());
        $this->assertSame(1, DB::table('appointments')->count());
    }

    public function test_a_retry_that_lost_the_race_replays_instead_of_answering_409(): void
    {
        $context = $this->context();
        $doctor = (string) DB::table('doctor_service_branches')
            ->where('id', $context['offering'])
            ->value('doctor_profile_id');

        // What the first attempt left behind: an appointment holding the slot, and the
        // idempotency record written in the same transaction.
        $appointment = $this->makeAppointment(
            $context['provider'],
            $context['branch'],
            $context['offering'],
            $doctor,
            $context['patient'],
            $context['slot'],
            '2027-11-10 09:00:00',
            '2027-11-10 09:30:00',
        );
        $this->makeReservation($context['provider'], $appointment, $context['slot'], $context['patient']);

        $keyHash = hash('sha256', 'key-race');
        $fingerprint = hash('sha256', $context['provider'].'|'.$context['slot'].'|'.$context['patient']);

        // The retry's own read happens before that transaction commits, so it misses the
        // record; the record lands immediately afterwards, which is the race.
        $armed = true;
        DB::listen(function ($query) use (&$armed, $context, $appointment, $keyHash, $fingerprint): void {
            $sql = strtolower(trim($query->sql));

            if (! $armed || ! str_contains($sql, 'booking_idempotency_records') || ! str_starts_with($sql, 'select')) {
                return;
            }

            $armed = false;

            DB::table('booking_idempotency_records')->insert([
                'id' => (string) Str::uuid(),
                'actor_user_id' => $context['actor'],
                'operation' => 'appointment.book',
                'key_hash' => $keyHash,
                'request_fingerprint' => $fingerprint,
                'result_reference' => $appointment,
                'result_status' => 'confirmed',
                'expires_at' => now()->addDays(90),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        $result = (app(BookingService::class))->book($context['provider'], $context['slot'], $context['patient'], $context['actor'], 'key-race', 'web', AppointmentHistory::PROVIDER);

        $this->assertTrue($result->replayed);
        $this->assertTrue($result->isSuccess());
        $this->assertSame($appointment, $result->appointmentId);
        $this->assertSame(200, $result->httpStatus());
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

        return [
            'provider' => $provider,
            'branch' => $branch,
            'offering' => $offering,
            'slot' => $this->makeSlot($provider, $branch, $offering, 1, '2027-11-10 09:00:00'),
            'patient' => $this->makePatient(),
            'actor' => $this->makeUser(),
        ];
    }
}
