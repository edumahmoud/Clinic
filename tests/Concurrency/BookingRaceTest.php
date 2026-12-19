<?php

declare(strict_types=1);

namespace Tests\Concurrency;

use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * Twenty callers, one slot: the patient's app, the clinic's reception and the call
 * centre all reach the same row at the same moment.
 *
 * Every attempt runs in its own process with its own database connection, so this is
 * the real race and not a simulation of it. What the database and the booking service
 * promise is that exactly one of them gets the appointment, and the rest are told why
 * they did not - with no second appointment, no second occupancy block and no second
 * live reservation left behind.
 */
final class BookingRaceTest extends TestCase
{
    use DatabaseMigrations;
    use TenantFixtures;

    private const RACERS = 20;

    public function test_twenty_callers_race_for_one_slot_and_exactly_one_wins(): void
    {
        $context = $this->context();
        $results = $this->race($context);

        $winners = array_values(array_filter($results, static fn (array $row): bool => in_array($row['status'], ['confirmed', 'pending_approval', 'awaiting_payment'], true)));

        fwrite(STDOUT, PHP_EOL.'=== booking race: '.self::RACERS.' simultaneous callers, one slot ==='.PHP_EOL);
        foreach ($results as $index => $row) {
            fwrite(STDOUT, sprintf(
                "  %2d  %-18s %-24s http %d%s",
                $index + 1,
                $row['status'],
                (string) ($row['reason'] ?? '-'),
                (int) $row['http'],
                PHP_EOL,
            ));
        }
        fwrite(STDOUT, sprintf(
            '  winners: %d   appointments: %d   reservations: %d   occupancy: %d%s',
            count($winners),
            DB::table('appointments')->count(),
            DB::table('appointment_reservations')->count(),
            DB::table('doctor_occupancy_blocks')->count(),
            PHP_EOL,
        ));

        $this->assertCount(1, $winners);
        $this->assertSame(1, DB::table('appointments')->count());
        $this->assertSame(1, DB::table('appointment_reservations')->count());
        $this->assertSame(1, DB::table('doctor_occupancy_blocks')->count());
        $this->assertSame('held', (string) DB::table('appointment_slots')->where('id', $context['slot'])->value('status'));
    }

    public function test_a_patient_and_the_front_desk_racing_end_with_one_appointment(): void
    {
        $context = $this->context();

        // Two attempts only: the patient's own token path and a member of staff booking
        // on their behalf. Same slot, same second.
        $results = $this->race($context, 2, [$context['patient'], $context['second_patient']]);

        fwrite(STDOUT, PHP_EOL.'=== patient vs front desk ==='.PHP_EOL);
        foreach ($results as $index => $row) {
            fwrite(STDOUT, sprintf("  %d  %-18s %-24s http %d%s", $index + 1, $row['status'], (string) ($row['reason'] ?? '-'), (int) $row['http'], PHP_EOL));
        }

        $winners = array_filter($results, static fn (array $row): bool => in_array($row['status'], ['confirmed', 'pending_approval', 'awaiting_payment'], true));

        $this->assertCount(1, $winners);
        $this->assertSame(1, DB::table('appointments')->count());
    }

    public function test_the_same_person_booking_twice_gets_one_appointment(): void
    {
        $context = $this->context();

        // The same patient, two devices, the same slot: one appointment, and the second
        // attempt is told the slot is taken rather than being given a duplicate.
        $results = $this->race($context, 2, [$context['patient'], $context['patient']]);

        fwrite(STDOUT, PHP_EOL.'=== same patient, two devices ==='.PHP_EOL);
        foreach ($results as $index => $row) {
            fwrite(STDOUT, sprintf("  %d  %-18s %-24s http %d%s", $index + 1, $row['status'], (string) ($row['reason'] ?? '-'), (int) $row['http'], PHP_EOL));
        }

        $winners = array_filter($results, static fn (array $row): bool => in_array($row['status'], ['confirmed', 'pending_approval', 'awaiting_payment'], true));

        $this->assertCount(1, $winners);
        $this->assertSame(1, DB::table('appointments')->count());
    }

    /**
     * Start every attempt before reading any answer, so they meet at the row together.
     *
     * @param  array<string, string>  $context
     * @param  list<string>|null  $patients  one patient per racer, when it matters
     * @return list<array<string, mixed>>
     */
    private function race(array $context, int $racers = self::RACERS, ?array $patients = null): array
    {
        $processes = [];
        $commands = [];

        for ($index = 0; $index < $racers; $index++) {
            $patient = $patients[$index] ?? $this->makePatient();
            $actor = $index % 2 === 0 ? $context['member'] : $this->makeUser();
            $role = $index % 2 === 0 ? 'provider' : 'patient';

            $command = [
                PHP_BINARY,
                __DIR__.'/booking_race_worker.php',
                $context['provider'],
                $context['slot'],
                $patient,
                $actor,
                $role,
                (string) Str::uuid(),
            ];

            $descriptors = [1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
            $process = proc_open($command, $descriptors, $pipes, base_path(), $this->childEnvironment());

            if (! is_resource($process)) {
                $this->fail('A racer could not be started.');
            }

            $processes[$index] = ['process' => $process, 'pipes' => $pipes];
        }

        $results = [];

        foreach ($processes as $index => $entry) {
            $stdout = (string) stream_get_contents($entry['pipes'][1]);
            $stderr = (string) stream_get_contents($entry['pipes'][2]);
            fclose($entry['pipes'][1]);
            fclose($entry['pipes'][2]);
            proc_close($entry['process']);

            $decoded = json_decode(trim($stdout), true);

            if (! is_array($decoded)) {
                $this->fail('Racer '.$index.' answered nothing readable. stdout: '.$stdout.' stderr: '.$stderr);
            }

            $results[] = $decoded;
        }

        return $results;
    }

    /**
     * The environment a child needs to reach the same database as the test.
     *
     * @return array<string, string>
     */
    private function childEnvironment(): array
    {
        $environment = [];

        foreach (getenv() as $key => $value) {
            if (is_string($value)) {
                $environment[$key] = $value;
            }
        }

        foreach (['DB_CONNECTION', 'DB_HOST', 'DB_PORT', 'DB_DATABASE', 'DB_USERNAME', 'DB_PASSWORD', 'APP_KEY', 'APP_ENV'] as $key) {
            $value = $_ENV[$key] ?? $_SERVER[$key] ?? getenv($key);

            if (is_string($value) && $value !== '') {
                $environment[$key] = $value;
            }
        }

        $environment['APP_ENV'] = 'testing';

        return $environment;
    }

    /**
     * @return array{provider: string, branch: string, doctor: string, offering: string, slot: string, patient: string, second_patient: string, member: string}
     */
    private function context(): array
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $service = $this->makeService($provider);
        $doctor = $this->makeDoctorProfile();
        $offering = $this->makeOffering($provider, $branch, $doctor, $service);
        $this->makeSchedule($provider, $offering, 1);

        return [
            'provider' => $provider,
            'branch' => $branch,
            'doctor' => $doctor,
            'offering' => $offering,
            'slot' => $this->makeSlot($provider, $branch, $offering, 1, now()->addDays(2)->format('Y-m-d').' 09:00:00'),
            'patient' => $this->makePatient(),
            'second_patient' => $this->makePatient(),
            'member' => $this->makeUser(),
        ];
    }
}
