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
    $row = $connection->selectOne('select version() as version');
    $server = is_object($row) && property_exists($row, 'version') ? (string) $row->version : 'unknown';

    return response()->json([
        'status' => 'ok',
        'engine' => $connection->getDriverName(),
        'server_version' => $server,
        'timezone' => (string) config('app.timezone'),
    ]);
})->name('health');
