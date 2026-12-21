<?php

declare(strict_types=1);

namespace Tests\Database;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Ten hires at the same moment, and ten numbers that do not collide.
 *
 * The number in a doctor's address is allocated from the table itself, so two
 * registrations can read the same "next number". The unique index refuses one of them and
 * the registration reads again - which is a property of the database under load, not of a
 * single call. This runs ten registrations as ten processes against the same database and
 * asks the only question that matters: did every one of them land, and did each get a
 * number of their own.
 *
 * The children commit, so the rows they leave are removed here before the next test runs.
 */
final class DoctorReferenceConcurrencyTest extends TestCase
{
    use RefreshDatabase;

    private const RUNNERS = 10;

    public function test_ten_registrations_at_once_all_land_with_their_own_number(): void
    {
        if (! function_exists('proc_open')) {
            $this->markTestSkipped('proc_open is not available in this environment.');
        }

        $connection = (array) config('database.connections.'.config('database.default'));

        if (($connection['driver'] ?? '') !== 'mysql') {
            $this->markTestSkipped('The race is a property of the database; this suite is not on MySQL.');
        }

        $environment = [
            'APP_ENV' => 'testing',
            'DB_CONNECTION' => 'mysql',
            'DB_HOST' => (string) ($connection['host'] ?? '127.0.0.1'),
            'DB_PORT' => (string) ($connection['port'] ?? '3306'),
            'DB_DATABASE' => (string) ($connection['database'] ?? ''),
            'DB_USERNAME' => (string) ($connection['username'] ?? ''),
            'DB_PASSWORD' => (string) ($connection['password'] ?? ''),
            'PATH' => (string) getenv('PATH'),
        ];

        // Each child writes its answer to a file, not down a pipe: ten processes sharing
        // four pipes is how a test deadlocks instead of proving anything. A deadline ends
        // the wait, so a stuck child is a failure with a reason rather than a hung job.
        $processes = [];

        for ($index = 0; $index < self::RUNNERS; $index++) {
            $licence = (string) (700000 + $index);
            $out = sys_get_temp_dir().'/doctor-race-'.$licence.'.out';
            $err = sys_get_temp_dir().'/doctor-race-'.$licence.'.err';

            @unlink($out);
            @unlink($err);

            $handle = proc_open(
                [PHP_BINARY, base_path('scripts/doctor-reference-race.php'), $licence],
                [1 => ['file', $out, 'w'], 2 => ['file', $err, 'w']],
                $pipes,
                base_path(),
                $environment,
            );

            if (! is_resource($handle)) {
                $this->fail('A registration process could not be started.');
            }

            $processes[] = ['handle' => $handle, 'out' => $out, 'err' => $err, 'licence' => $licence];
        }

        $deadline = microtime(true) + 90;

        while (true) {
            $running = 0;

            foreach ($processes as $index => $process) {
                if (isset($processes[$index]['code'])) {
                    continue;
                }

                $status = proc_get_status($process['handle']);

                if ($status['running']) {
                    $running++;

                    continue;
                }

                // Read once: a second read of a finished process answers -1.
                $processes[$index]['code'] = (int) $status['exitcode'];
            }

            if ($running === 0) {
                break;
            }

            if (microtime(true) > $deadline) {
                foreach ($processes as $process) {
                    proc_terminate($process['handle']);
                }

                $this->fail('A registration process did not finish within 90 seconds.');
            }

            usleep(100_000);
        }

        $numbers = [];
        $failures = [];

        foreach ($processes as $process) {
            $code = $process['code'] ?? -1;
            proc_close($process['handle']);

            $answer = trim((string) @file_get_contents($process['out']));
            $error = trim((string) @file_get_contents($process['err']));

            @unlink($process['out']);
            @unlink($process['err']);

            if ($code !== 0) {
                $failures[] = $process['licence'].': '.($error !== '' ? $error : 'exit '.$code);

                continue;
            }

            $numbers[] = (int) $answer;
        }

        $this->assertSame([], $failures, 'every registration should land: '.implode(' · ', $failures));
        $this->assertCount(self::RUNNERS, $numbers);
        $this->assertCount(self::RUNNERS, array_unique($numbers), 'ten registrations, ten different numbers: '.implode(',', $numbers));
    }
}
