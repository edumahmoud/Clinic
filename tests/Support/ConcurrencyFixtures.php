<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Support\Str;
use PDO;
use Throwable;

/**
 * A second, independent connection, and rows committed through it.
 *
 * A test that proves a lock exists needs a competing session, and a competing
 * session can only see committed rows. These fixtures write those rows through raw
 * PDO; tearDown removes them after the framework has rolled its own transaction
 * back, so nothing leaks into the tests that run next.
 */
trait ConcurrencyFixtures
{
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

    protected function secondConnection(): PDO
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
     * @return array{provider: string, branch: string, doctor: string, doctor_user: string, offering: string, slot: string, patient: string, actor: string}
     */
    protected function seedCommitted(PDO $pdo): array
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
            // The letter is part of the service: without one it mints no reference and the
            // booking is refused, which is not what these tests are about.
            "insert into provider_services (id, provider_id, service_code, booking_letter, name_ar, name_en, default_duration_minutes, status)
             values (%s, %s, 'C1', 'C', 'استشارة', 'Consultation', 30, 'active')",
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
            'branch' => $branch,
            'doctor' => $doctor,
            'doctor_user' => $doctorUser,
            'offering' => $offering,
            'slot' => $slot,
            'patient' => $patient,
            'actor' => $actor,
        ];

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
