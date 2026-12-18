<?php

declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Guards the engine decision at configuration level: if someone re-adds a
 * SQLite, PostgreSQL or SQL Server connection, this fails before a test can
 * quietly pass on the wrong engine.
 */
final class DatabaseEngineConfigTest extends TestCase
{
    public function test_only_the_mysql_connection_is_configured(): void
    {
        /** @var array<string, mixed> $connections */
        $connections = (array) config('database.connections');

        $this->assertSame(['mysql'], array_keys($connections));
        $this->assertSame('mysql', config('database.default'));
    }

    public function test_mysql_connection_pins_innodb_and_utf8mb4(): void
    {
        $this->assertSame('InnoDB', config('database.connections.mysql.engine'));
        $this->assertSame('utf8mb4', config('database.connections.mysql.charset'));
        $this->assertSame('+00:00', config('database.connections.mysql.timezone'));
    }
}
