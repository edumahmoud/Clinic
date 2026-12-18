<?php

declare(strict_types=1);

namespace Tests\Concurrency;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PDO;
use PDOException;
use Tests\TestCase;

/**
 * The booking design depends on MySQL row locks: a guard row is locked with
 * SELECT ... FOR UPDATE and a second transaction must wait for it. These tests
 * prove the engine contract the design assumes, on the real server.
 */
final class MySqlLockingContractTest extends TestCase
{
    use RefreshDatabase;

    public function test_server_contract_is_innodb_repeatable_read_strict(): void
    {
        $isolation = DB::selectOne('select @@transaction_isolation as level');
        $sqlMode = DB::selectOne('select @@sql_mode as mode');

        $this->assertSame('REPEATABLE-READ', strtoupper((string) $isolation->level));
        $this->assertStringContainsString('STRICT_TRANS_TABLES', (string) $sqlMode->mode);
    }

    public function test_second_connection_waits_for_a_locked_row(): void
    {
        $second = $this->secondConnection();

        $providerId = (string) Str::uuid();
        $second->exec(sprintf(
            "insert into providers (id, provider_type, legal_name, display_name, country_code, default_currency, status)
             values (%s, 'clinic', 'Lock Clinic LLC', 'Lock Clinic', 'EG', 'EGP', 'active')",
            $second->quote($providerId)
        ));

        try {
            DB::beginTransaction();
            DB::table('providers')->where('id', $providerId)->lockForUpdate()->first();

            $second->exec('set session innodb_lock_wait_timeout = 1');
            $second->beginTransaction();

            $started = microtime(true);
            $errorCode = null;

            try {
                $second->query('select id from providers where id = '.$second->quote($providerId).' for update')->fetchAll();
            } catch (PDOException $exception) {
                $errorCode = $exception->errorInfo[1] ?? null;
            }

            $elapsed = microtime(true) - $started;

            if ($second->inTransaction()) {
                $second->rollBack();
            }
            DB::rollBack();

            $this->assertSame(1205, $errorCode, 'The second connection must hit an InnoDB lock wait timeout.');
            $this->assertGreaterThan(0.9, $elapsed, 'The second connection must actually wait for the lock.');
        } finally {
            $second->exec('delete from providers where id = '.$second->quote($providerId));
        }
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
}
