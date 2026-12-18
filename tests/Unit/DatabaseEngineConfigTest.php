<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\DatabaseEngineGuard;
use RuntimeException;
use Tests\TestCase;

/**
 * Guards the engine decision at configuration level. Newer Laravel versions
 * merge the framework's default connection list, so the guarantee is enforced by
 * the boot guard plus these assertions rather than by the config file alone.
 */
final class DatabaseEngineConfigTest extends TestCase
{
    public function test_mysql_is_the_default_connection_and_the_guard_accepts_it(): void
    {
        $this->assertSame('mysql', config('database.default'));

        DatabaseEngineGuard::assertMysqlIsTheDefault();

        $this->addToAssertionCount(1);
    }

    public function test_mysql_connection_pins_innodb_and_utf8mb4(): void
    {
        $this->assertSame('InnoDB', config('database.connections.mysql.engine'));
        $this->assertSame('utf8mb4', config('database.connections.mysql.charset'));
        $this->assertSame('+00:00', config('database.connections.mysql.timezone'));
    }

    public function test_guard_refuses_another_engine(): void
    {
        config(['database.default' => 'sqlite']);

        $this->expectException(RuntimeException::class);

        DatabaseEngineGuard::assertMysqlIsTheDefault();
    }
}
