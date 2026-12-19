<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Create the local databases
|--------------------------------------------------------------------------
|
| `php artisan migrate` expects its database to exist already, and the same is
| true of the test database. Creating them is the one step that cannot go
| through Laravel, so it happens here with plain PDO: no mysql.exe on PATH and
| no shell quoting to get wrong.
|
| Usage:
|   php scripts/local-create-databases.php <host> <port> <user> <password> <database> [test database]
|
| Every database is created with the collation the schema requires
| (utf8mb4_0900_ai_ci), and creating one that already exists is not an error.
*/

$arguments = array_slice($argv, 1);

[$host, $port, $user, $password, $database, $testDatabase] = array_pad($arguments, 6, null);

if ($host === null || $port === null || $user === null || $database === null) {
    fwrite(STDERR, "usage: php scripts/local-create-databases.php <host> <port> <user> <password> <database> [test database]\n");
    exit(2);
}

$names = array_values(array_filter([$database, $testDatabase], static fn (?string $name): bool => $name !== null && $name !== ''));

foreach ($names as $name) {
    if (preg_match('/^[A-Za-z0-9_]+$/', $name) !== 1) {
        fwrite(STDERR, "database name may only contain letters, digits and underscores: {$name}\n");
        exit(2);
    }
}

try {
    $pdo = new PDO(
        sprintf('mysql:host=%s;port=%d', $host, (int) $port),
        $user,
        (string) $password,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5],
    );
} catch (PDOException $error) {
    fwrite(STDERR, "cannot reach MySQL at {$host}:{$port} — {$error->getMessage()}\n");
    exit(1);
}

foreach ($names as $name) {
    $pdo->exec(sprintf(
        'CREATE DATABASE IF NOT EXISTS `%s` CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci',
        $name,
    ));

    echo "database ready: {$name}\n";
}

exit(0);
