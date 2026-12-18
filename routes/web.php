<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/*
| The only HTTP surface in Phase 1 is the readiness endpoint. It proves the
| process can reach MySQL 8.4 and reports the engine it is actually talking to,
| so a misconfigured environment fails visibly instead of silently.
*/

Route::get('/', function () {
    $connection = DB::connection();

    $payload = [
        'status' => 'ok',
        'engine' => $connection->getDriverName(),
        'timezone' => (string) config('app.timezone'),
    ];

    // The exact server version is a reconnaissance detail, so it is reported only
    // outside production; the health of the process is what the page answers.
    if (! app()->isProduction()) {
        $row = $connection->selectOne('select version() as version');
        $payload['server_version'] = is_object($row) && property_exists($row, 'version')
            ? (string) $row->version
            : 'unknown';
    }

    return response()->json($payload);
})->name('health');
