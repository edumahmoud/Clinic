<?php

declare(strict_types=1);

namespace Tests\Concurrency;

use App\Booking\BookingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PDO;
use Tests\Support\TenantFixtures;
use Tests\TestCase;
use Throwable;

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
    use RefreshDatabase;
    use TenantFixtures;

    /** @var list<array<string, string>> */
    private array $committedSeeds = [];

    protected function tearDown(): void
    {
        parent::tearDown();

        if ($this->committedSeeds === []) {
            return;
        }

        try {
            $pdo = $this->secondConnection();
        } catch (Throwable) {
            return;
        }

        foreach ($this->committedSeeds as $seed) {
            $this->deleteCommitted($pdo, $seed);
        }

        $this->committedSeeds = [];
    }

    public function test_an_instant_pay_at_clinic_booking_is_confirmed(): void
    {
        $context = $this->context();

        $result = (new BookingService)->book(
            $context['provider'], $context['slot'], $context['patient'], $context['actor'], 'key-1'
        );

        $this->assertTrue($result->isSuccess());
        $this->assertSame('confirmed', $result->status);
        $this->assertSame(1, DB::table('appointments')->count());
        $this->assertSame(1, DB::table('doctor_occupancy_blocks')->count());
        $this->assertSame('held', DB::table('appointment_slots')->where('id', $context['slot'])->value('status'));
    }

    public function test_the_same_idempotency_key_returns_the_same_appointment(): void
    {
        $context = $this->context();
        $service = new BookingService;

        $first = $service->book($context['provider'], $context['slot'], $context['patient'], $context['actor'], 'key-1');
        $second = $service->book($context['provider'], $context['slot'], $context['patient'], $context['actor'], 'key-1');

        $this->assertSame($first->appointmentId, $second->appointmentId);
        $this->assertTrue($second->replayed);
        $this->assertSame(1, DB::table('appointments')->count());
    }

    public function test_the_same_key_with_a_different_payload_is_refused(): void
    {
        $context = $this->context();
        $otherSlot = $this->makeSlot($context['provider'], $context['branch'], $context['offering'], 1, '2027-05-03 09:00:00');
        $service = new BookingService;

        $service->book($context['provider'], $context['slot'], $context['patient'], $context['actor'], 'key-1');

        $replay = $service->book($context['provider'], $otherSlot, $context['patient'], $context['actor'], 'key-1');

        $this->assertFalse($replay->isSuccess());
        $this->assertSame('conflict', $replay->status);
        $this->assertSame('idempotency_key_reused_with_different_payload', $replay->reason);
        $this->assertSame(1, DB::table('appointments')->count());
    }

    public function test_a_second_booking_for_the_same_slot_is_refused(): void
    {
        $context = $this->context();
        $service = new BookingService;

        $first = $service->book($context['provider'], $context['slot'], $context['patient'], $context['actor'], 'key-1');
        $second = $service->book($context['provider'], $context['slot'], $this->makePatient(), $context['actor'], 'key-2');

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

        $blocked = (new BookingService)->book(
            $seeded['provider'], $seeded['slot'], $seeded['patient'], $seeded['actor'], 'key-guard'
        );

        $this->assertFalse($blocked->isSuccess());
        $this->assertSame('conflict', $blocked->status);
        $this->assertSame('lock_wait_timeout', $blocked->reason);
        $this->assertSame(409, $blocked->httpStatus());
        $this->assertSame(0, DB::table('appointments')->count());

        $pdo->rollBack();

        $released = (new BookingService)->book(
            $seeded['provider'], $seeded['slot'], $seeded['patient'], $seeded['actor'], 'key-guard'
        );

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

    private function secondConnection(): PDO
    {
        /** @var array{host: string, port: string, database: string, username: string, password: string} $config */
        $config = (array) config('database.connections.mysql');

        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
            $config['host'],
            $config['port'],
            $config['database']
        );

        return new PDO($dsn, $config['username'], $config['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]);
    }

    /**
     * Rows the second connection can see: they must be committed, so they are
     * written through the raw connection rather than the test transaction.
     *
     * @return array{provider: string, doctor: string, doctor_user: string, slot: string, patient: string, actor: string}
     */
    private function seedCommitted(PDO $pdo): array
    {
        $provider = (string) Str::uuid();
        $branch = (string) Str::uuid();
        $doctorUser = (string) Str::uuid();
        $doctor = (string) Str::uuid();
        $service = (string) Str::uuid();
        $offering = (string) Str::uuid();
        $slot = (string) Str::uuid();
        $patient = (string) Str::uuid();
        $actor = (string) Str::uuid();

        $pdo->exec(sprintf(
            "insert into providers (id, provider_type, legal_name, display_name, country_code, default_currency, status)
             values (%s, 'clinic', 'Concurrency Clinic', 'Concurrency Clinic', 'EG', 'EGP', 'active')",
            $pdo->quote($provider)
        ));
        $pdo->exec(sprintf(
            "insert into branches (id, provider_id, code, name, country_code, timezone, status)
             values (%s, %s, 'C1', 'Concurrency Branch', 'EG', 'Africa/Cairo', 'active')",
            $pdo->quote($branch),
            $pdo->quote($provider)
        ));
        foreach ([[$doctorUser, 'doctor'], [$actor, 'actor']] as [$userId, $label]) {
            $pdo->exec(sprintf(
                "insert into users (id, name, email, account_status) values (%s, %s, %s, 'active')",
                $pdo->quote($userId),
                $pdo->quote('Concurrency '.$label),
                $pdo->quote($label.'.'.substr($userId, 0, 8).'@example.test')
            ));
        }
        $pdo->exec(sprintf(
            "insert into doctor_profiles (id, user_id, license_number, verification_status)
             values (%s, %s, %s, 'verified')",
            $pdo->quote($doctor),
            $pdo->quote($doctorUser),
            $pdo->quote((string) random_int(1000000, 9999999))
        ));
        $pdo->exec(sprintf(
            "insert into provider_services (id, provider_id, service_code, name_ar, name_en, default_duration_minutes, status)
             values (%s, %s, 'C1', 'استشارة', 'Consultation', 30, 'active')",
            $pdo->quote($service),
            $pdo->quote($provider)
        ));
        $pdo->exec(sprintf(
            "insert into doctor_service_branches (id, provider_id, branch_id, doctor_profile_id, provider_service_id,
                booking_mode, duration_minutes, price_minor, currency, collection_policy, status)
             values (%s, %s, %s, %s, %s, 'instant', 30, 25000, 'EGP', 'pay_at_clinic', 'active')",
            $pdo->quote($offering),
            $pdo->quote($provider),
            $pdo->quote($branch),
            $pdo->quote($doctor),
            $pdo->quote($service)
        ));
        $pdo->exec(sprintf(
            "insert into appointment_slots (id, provider_id, branch_id, offering_id, schedule_version, starts_at, ends_at, capacity, status)
             values (%s, %s, %s, %s, 1, '2027-05-04 09:00:00', '2027-05-04 09:30:00', 1, 'open')",
            $pdo->quote($slot),
            $pdo->quote($provider),
            $pdo->quote($branch),
            $pdo->quote($offering)
        ));
        $pdo->exec(sprintf(
            "insert into patients (id, display_name, locale, status) values (%s, 'Concurrency Patient', 'ar', 'active')",
            $pdo->quote($patient)
        ));

        $seed = [
            'provider' => $provider,
            'doctor' => $doctor,
            'doctor_user' => $doctorUser,
            'slot' => $slot,
            'patient' => $patient,
            'actor' => $actor,
        ];

        // These rows are committed, so the test transaction cannot undo them.
        // tearDown removes them once the framework has rolled back.
        $this->committedSeeds[] = $seed;

        return $seed;
    }

    /**
     * Remove a committed seed in foreign-key order.
     *
     * @param  array<string, string>  $seed
     */
    private function deleteCommitted(PDO $pdo, array $seed): void
    {
        $targets = [
            ['delete from booking_idempotency_records where actor_user_id = %s', $seed['actor']],
            ['delete from doctor_occupancy_blocks where provider_id = %s', $seed['provider']],
            ['delete from appointment_reservations where provider_id = %s', $seed['provider']],
            ['delete from appointments where provider_id = %s', $seed['provider']],
            ['delete from appointment_slots where provider_id = %s', $seed['provider']],
            ['delete from doctor_schedule_guards where doctor_profile_id = %s', $seed['doctor']],
            ['delete from doctor_service_branches where provider_id = %s', $seed['provider']],
            ['delete from provider_services where provider_id = %s', $seed['provider']],
            ['delete from doctor_profiles where id = %s', $seed['doctor']],
            ['delete from patients where id = %s', $seed['patient']],
            ['delete from branches where provider_id = %s', $seed['provider']],
            ['delete from users where id = %s', $seed['doctor_user']],
            ['delete from users where id = %s', $seed['actor']],
            ['delete from providers where id = %s', $seed['provider']],
        ];

        foreach ($targets as [$sql, $value]) {
            try {
                $pdo->exec(sprintf($sql, $pdo->quote($value)));
            } catch (Throwable) {
                // A failed cleanup must not mask the test's own result.
            }
        }
    }
}
