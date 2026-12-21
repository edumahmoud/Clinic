<?php

declare(strict_types=1);

namespace Tests\Database;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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

        $processes = [];

        for ($index = 0; $index < self::RUNNERS; $index++) {
            $licence = (string) (700000 + $index);

            $handle = proc_open(
                [PHP_BINARY, base_path('scripts/doctor-reference-race.php'), $licence],
                [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                $pipes,
                base_path(),
                $environment,
            );

            if (! is_resource($handle)) {
                $this->fail('A registration process could not be started.');
            }

            $processes[] = ['handle' => $handle, 'pipes' => $pipes, 'licence' => $licence];
        }

        $numbers = [];
        $failures = [];

        foreach ($processes as $process) {
            $out = (string) stream_get_contents($process['pipes'][1]);
            $err = (string) stream_get_contents($process['pipes'][2]);
            fclose($process['pipes'][1]);
            fclose($process['pipes'][2]);
            $code = proc_close($process['handle']);

            if ($code !== 0) {
                $failures[] = $process['licence'].': '.trim($err);

                continue;
            }

            $numbers[] = (int) trim($out);
        }

        // The rows the children committed are theirs, not the test's: removed here so the
        // next test starts from the same empty table.
        DB::table('doctor_profiles')->whereBetween('license_number', ['700000', '700009'])->delete();
        DB::table('users')->where('email', 'like', 'race70000%@example.test')->delete();

        $this->assertSame([], $failures, 'every registration should land: '.implode(' · ', $failures));
        $this->assertCount(self::RUNNERS, $numbers);
        $this->assertCount(self::RUNNERS, array_unique($numbers), 'ten registrations, ten different numbers: '.implode(',', $numbers));
    }
}
