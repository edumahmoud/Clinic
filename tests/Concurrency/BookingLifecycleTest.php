<?php

declare(strict_types=1);

namespace Tests\Concurrency;

use App\Booking\AppointmentHistory;
use App\Booking\BookingService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\ConcurrencyFixtures;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * The rest of the booking lifecycle: expiry, cancellation and reschedule.
 *
 * Everything runs against MySQL 8.4 with real rows and real locks. The reschedule
 * tests care about lock order, because two reschedules that touch the same doctor
 * and two different dates are exactly the case where a careless implementation
 * deadlocks instead of failing cleanly.
 */
final class BookingLifecycleTest extends TestCase
{
    use ConcurrencyFixtures;
    use RefreshDatabase;
    use TenantFixtures;

    public function test_an_expired_hold_returns_the_slot_to_availability(): void
    {
        $context = $this->context('online_required');
        $service = app(BookingService::class);

        $booked = $service->book(
            $context['provider'], $context['slot'], $context['patient'], $context['actor'], 'key-hold', 'web', AppointmentHistory::PROVIDER);

        $this->assertSame('awaiting_payment', $booked->status);

        // The deadline passes while nobody is looking.
        DB::table('appointment_reservations')
            ->where('appointment_id', $booked->appointmentId)
            ->update(['expires_at' => now()->subMinute()]);

        $this->artisan('bookings:release-expired-holds')->assertSuccessful();

        $this->assertSame('expired', DB::table('appointments')->where('id', $booked->appointmentId)->value('status'));
        $this->assertSame(
            'expired',
            DB::table('appointment_reservations')->where('appointment_id', $booked->appointmentId)->value('state')
        );
        $this->assertSame('released', DB::table('doctor_occupancy_blocks')->where('appointment_id', $booked->appointmentId)->value('status'));
        $this->assertSame('open', DB::table('appointment_slots')->where('id', $context['slot'])->value('status'));

        // Two transitions in the same second share a timestamp, so select the
        // transition itself rather than relying on recency.
        $history = (array) DB::table('appointment_status_history')
            ->where('appointment_id', $booked->appointmentId)
            ->where('to_status', 'expired')
            ->first();

        $this->assertSame('system', $history['actor_role']);
        $this->assertSame('reservation_expired', $history['reason']);

        // Released capacity is really available: someone else can take the slot.
        $rebooked = $service->book(
            $context['provider'], $context['slot'], $this->makePatient(), $context['actor'], 'key-rebook', 'web', AppointmentHistory::PROVIDER);

        $this->assertTrue($rebooked->isSuccess());
    }

    public function test_the_expiry_sweep_can_run_twice_without_double_releasing(): void
    {
        $context = $this->context('online_required');
        $service = app(BookingService::class);

        $booked = $service->book(
            $context['provider'], $context['slot'], $context['patient'], $context['actor'], 'key-hold', 'web', AppointmentHistory::PROVIDER);

        DB::table('appointment_reservations')
            ->where('appointment_id', $booked->appointmentId)
            ->update(['expires_at' => now()->subMinute()]);

        $this->artisan('bookings:release-expired-holds')->assertSuccessful();
        $this->artisan('bookings:release-expired-holds')->assertSuccessful();

        $this->assertSame(
            1,
            DB::table('appointment_status_history')
                ->where('appointment_id', $booked->appointmentId)
                ->where('to_status', 'expired')
                ->count()
        );
        $this->assertSame('open', DB::table('appointment_slots')->where('id', $context['slot'])->value('status'));
    }

    public function test_cancelling_an_appointment_releases_the_slot_and_records_who_and_why(): void
    {
        $context = $this->context();
        $service = app(BookingService::class);

        $booked = $service->book(
            $context['provider'], $context['slot'], $context['patient'], $context['actor'], 'key-1', 'web', AppointmentHistory::PROVIDER);

        $this->assertTrue($booked->isSuccess());
        $this->assertSame('held', DB::table('appointment_slots')->where('id', $context['slot'])->value('status'));

        $cancelled = $service->cancel(
            $context['provider'],
            (string) $booked->appointmentId,
            $context['actor'],
            'patient',
            'travel plans changed',
        );

        $this->assertTrue($cancelled->isSuccess());
        $this->assertSame('cancelled_by_patient', $cancelled->status);
        $this->assertSame(200, $cancelled->httpStatus());
        $this->assertSame(
            'cancelled_by_patient',
            DB::table('appointments')->where('id', $booked->appointmentId)->value('status')
        );
        $this->assertSame('open', DB::table('appointment_slots')->where('id', $context['slot'])->value('status'));
        $this->assertSame(
            'released',
            DB::table('appointment_reservations')->where('appointment_id', $booked->appointmentId)->value('state')
        );
        $this->assertSame(
            'released',
            DB::table('doctor_occupancy_blocks')->where('appointment_id', $booked->appointmentId)->value('status')
        );

        $history = (array) DB::table('appointment_status_history')
            ->where('appointment_id', $booked->appointmentId)
            ->where('to_status', 'cancelled_by_patient')
            ->first();

        $this->assertSame('confirmed', $history['from_status']);
        $this->assertSame($context['actor'], $history['actor_user_id']);
        $this->assertSame('patient', $history['actor_role']);
        $this->assertSame('travel plans changed', $history['reason']);
        $this->assertNotNull($history['occurred_at']);

        // The same cancellation asked twice is not a second cancellation.
        $again = $service->cancel(
            $context['provider'],
            (string) $booked->appointmentId,
            $context['actor'],
            'patient',
            'travel plans changed',
        );

        $this->assertTrue($again->isSuccess());
        $this->assertTrue($again->replayed);

        // The freed slot can be booked by someone else.
        $rebooked = $service->book(
            $context['provider'], $context['slot'], $this->makePatient(), $context['actor'], 'key-2', 'web', AppointmentHistory::PROVIDER);

        $this->assertTrue($rebooked->isSuccess());
    }

    public function test_a_reschedule_moves_the_appointment_and_frees_the_old_slot(): void
    {
        $context = $this->context();
        $service = app(BookingService::class);

        $booked = $service->book(
            $context['provider'], $context['slot'], $context['patient'], $context['actor'], 'key-1', 'web', AppointmentHistory::PROVIDER);

        $newSlot = $this->makeSlot($context['provider'], $context['branch'], $context['offering'], 1, '2027-06-02 09:00:00');

        $moved = $service->reschedule(
            $context['provider'],
            (string) $booked->appointmentId,
            $newSlot,
            $context['actor'],
            'patient',
        );

        $this->assertTrue($moved->isSuccess());
        $this->assertSame('rescheduled', $moved->status);
        $this->assertNotSame($booked->appointmentId, $moved->appointmentId);

        $new = (array) DB::table('appointments')->where('id', $moved->appointmentId)->first();

        $this->assertSame($booked->appointmentId, $new['rescheduled_from_id']);
        $this->assertSame($newSlot, $new['slot_id']);
        $this->assertSame('confirmed', $new['status']);
        $this->assertSame('2027-06-02 09:00:00', CarbonImmutable::parse((string) $new['starts_at'], 'UTC')->toDateTimeString());

        $this->assertSame('rescheduled', DB::table('appointments')->where('id', $booked->appointmentId)->value('status'));
        $this->assertSame('open', DB::table('appointment_slots')->where('id', $context['slot'])->value('status'));
        $this->assertSame('held', DB::table('appointment_slots')->where('id', $newSlot)->value('status'));
        $this->assertSame(
            'released',
            DB::table('appointment_reservations')->where('appointment_id', $booked->appointmentId)->value('state')
        );
        $this->assertSame(
            'confirmed',
            DB::table('appointment_reservations')->where('appointment_id', $moved->appointmentId)->value('state')
        );
        $this->assertSame(
            'active',
            DB::table('doctor_occupancy_blocks')->where('appointment_id', $moved->appointmentId)->value('status')
        );
        $this->assertSame(
            'released',
            DB::table('doctor_occupancy_blocks')->where('appointment_id', $booked->appointmentId)->value('status')
        );

        $this->assertSame(
            1,
            DB::table('appointment_status_history')
                ->where('appointment_id', $booked->appointmentId)
                ->where('to_status', 'rescheduled')
                ->count()
        );
    }

    public function test_a_reschedule_to_a_booked_slot_is_refused(): void
    {
        $context = $this->context();
        $service = app(BookingService::class);

        $first = $service->book(
            $context['provider'], $context['slot'], $context['patient'], $context['actor'], 'key-1', 'web', AppointmentHistory::PROVIDER);

        $takenSlot = $this->makeSlot($context['provider'], $context['branch'], $context['offering'], 1, '2027-06-03 09:00:00');

        $second = $service->book(
            $context['provider'], $takenSlot, $this->makePatient(), $context['actor'], 'key-2', 'web', AppointmentHistory::PROVIDER);

        $this->assertTrue($second->isSuccess());

        $refused = $service->reschedule(
            $context['provider'],
            (string) $first->appointmentId,
            $takenSlot,
            $context['actor'],
            'patient',
        );

        $this->assertFalse($refused->isSuccess());
        $this->assertSame('conflict', $refused->status);
        $this->assertContains($refused->reason, ['slot_not_open', 'slot_already_reserved']);
        $this->assertSame(409, $refused->httpStatus());

        // Nothing moved: the original appointment still holds its own slot.
        $this->assertSame('confirmed', DB::table('appointments')->where('id', $first->appointmentId)->value('status'));
        $this->assertSame('held', DB::table('appointment_slots')->where('id', $context['slot'])->value('status'));
        $this->assertSame(2, DB::table('appointments')->count());
    }

    public function test_two_reschedules_for_the_same_doctor_do_not_deadlock(): void
    {
        $pdo = $this->secondConnection();
        $seeded = $this->seedCommitted($pdo);

        $service = app(BookingService::class);

        $booked = $service->book(
            $seeded['provider'], $seeded['slot'], $seeded['patient'], $seeded['actor'], 'key-1', 'web', AppointmentHistory::PROVIDER);

        $this->assertTrue($booked->isSuccess());

        $laterSlot = $this->makeSlot($seeded['provider'], $seeded['branch'], $seeded['offering'], 1, '2027-05-05 09:00:00');

        // The competing writer takes the later date first, which is the order that
        // would deadlock a careless implementation: it holds the row this
        // reschedule needs second while the reschedule holds the row it needs first.
        $pdo->beginTransaction();
        $pdo->exec(sprintf(
            "insert into doctor_schedule_guards (doctor_profile_id, service_date, created_at) values (%s, '2027-05-05', now(6))",
            $pdo->quote($seeded['doctor'])
        ));
        $pdo->query(sprintf(
            'select doctor_profile_id from doctor_schedule_guards where doctor_profile_id = %s and service_date = %s for update',
            $pdo->quote($seeded['doctor']),
            $pdo->quote('2027-05-05')
        ))->fetchAll();

        DB::statement('set session innodb_lock_wait_timeout = 1');

        $blocked = $service->reschedule(
            $seeded['provider'],
            (string) $booked->appointmentId,
            $laterSlot,
            $seeded['actor'],
            'patient',
        );

        // A wait, not a deadlock: the reschedule takes both dates in one fixed
        // order, so the competing holder can only make it wait.
        $this->assertFalse($blocked->isSuccess());
        $this->assertSame('conflict', $blocked->status);
        $this->assertSame('lock_wait_timeout', $blocked->reason);

        // No partial move: the appointment and its slot are untouched.
        $this->assertSame('confirmed', DB::table('appointments')->where('id', $booked->appointmentId)->value('status'));
        $this->assertSame('held', DB::table('appointment_slots')->where('id', $seeded['slot'])->value('status'));
        $this->assertSame('open', DB::table('appointment_slots')->where('id', $laterSlot)->value('status'));
        $this->assertSame(1, DB::table('appointments')->count());

        $pdo->rollBack();

        $moved = $service->reschedule(
            $seeded['provider'],
            (string) $booked->appointmentId,
            $laterSlot,
            $seeded['actor'],
            'patient',
        );

        $this->assertTrue($moved->isSuccess());
        $this->assertSame('held', DB::table('appointment_slots')->where('id', $laterSlot)->value('status'));
        $this->assertSame('open', DB::table('appointment_slots')->where('id', $seeded['slot'])->value('status'));
    }

    public function test_the_expiry_sweep_is_registered_with_the_scheduler(): void
    {
        $commands = array_map(
            static fn ($event): string => (string) $event->command,
            app(Schedule::class)->events()
        );

        $this->assertTrue(
            collect($commands)->contains(
                static fn (string $command): bool => str_contains($command, 'bookings:release-expired-holds')
            ),
            'The expiry sweep is not scheduled; expired holds would never be released.'
        );
    }

    public function test_appointment_history_is_append_only(): void
    {
        $context = $this->context();

        (app(BookingService::class))->book(
            $context['provider'], $context['slot'], $context['patient'], $context['actor'], 'key-1', 'web', AppointmentHistory::PROVIDER);

        $this->assertSame(1, DB::table('appointment_status_history')->count());

        $this->expectException(QueryException::class);

        DB::table('appointment_status_history')->update(['to_status' => 'tampered']);
    }

    /**
     * @return array{provider: string, branch: string, doctor: string, offering: string, slot: string, patient: string, actor: string}
     */
    private function context(string $collectionPolicy = 'pay_at_clinic'): array
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $service = $this->makeService($provider);
        $doctor = $this->makeDoctorProfile();

        $offering = (string) Str::uuid();
        DB::table('doctor_service_branches')->insert([
            'id' => $offering,
            'provider_id' => $provider,
            'branch_id' => $branch,
            'doctor_profile_id' => $doctor,
            'provider_service_id' => $service,
            'booking_mode' => 'instant',
            'duration_minutes' => 30,
            'price_minor' => 25000,
            'currency' => 'EGP',
            'collection_policy' => $collectionPolicy,
            'status' => 'active',
        ]);

        return [
            'provider' => $provider,
            'branch' => $branch,
            'doctor' => $doctor,
            'offering' => $offering,
            'slot' => $this->makeSlot($provider, $branch, $offering, 1, '2027-06-01 09:00:00'),
            'patient' => $this->makePatient(),
            'actor' => $this->makeUser(),
        ];
    }
}
