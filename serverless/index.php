<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$storage = '/tmp/storage';
$bootstrap = '/tmp/bootstrap';

foreach (['framework/views', 'framework/cache', 'framework/sessions', 'logs', 'app/public'] as $dir) {
    $path = $storage.'/'.$dir;

    if (! is_dir($path)) {
        @mkdir($path, 0777, true);
    }
}

if (! is_dir($bootstrap.'/cache')) {
    @mkdir($bootstrap.'/cache', 0777, true);
}

if (! is_file($bootstrap.'/providers.php') && is_file($root.'/bootstrap/providers.php')) {
    @copy($root.'/bootstrap/providers.php', $bootstrap.'/providers.php');
}

// The platform hands every request to this function and drops the "/api" prefix on
// the way in, so the versioned API would arrive as "/v1/...". Put the prefix back:
// the routes are registered under /api/v1 and every client calls them there.
$uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
$path = (string) (parse_url($uri, PHP_URL_PATH) ?? '/');

if ($path === '/v1' || str_starts_with($path, '/v1/')) {
    $query = (string) ($_SERVER['QUERY_STRING'] ?? '');
    $_SERVER['REQUEST_URI'] = '/api'.$path.($query !== '' ? '?'.$query : '');
}

if (str_contains((string) ($_SERVER['REQUEST_URI'] ?? ''), '__diag')) {
    header('Content-Type: application/json');
    echo json_encode([
        'REQUEST_URI' => $_SERVER['REQUEST_URI'] ?? null,
        'SCRIPT_NAME' => $_SERVER['SCRIPT_NAME'] ?? null,
        'PATH_INFO' => $_SERVER['PATH_INFO'] ?? null,
        'ORIGINAL_URL' => $_SERVER['HTTP_X_ORIGINAL_URL'] ?? null,
        'MATCHED_PATH' => $_SERVER['HTTP_X_MATCHED_PATH'] ?? null,
        'VERCEL_URL' => $_SERVER['HTTP_X_VERCEL_...'] ?? null,
        'QUERY' => $_SERVER['QUERY_STRING'] ?? null,
        'ALL_KEYS' => array_values(array_filter(array_keys($_SERVER), static fn ($k) => str_starts_with($k, 'HTTP_X_') || str_starts_with($k, 'VERCEL'))),
    ]);
    exit;
}

require $root.'/vendor/autoload.php';

$app = require $root.'/bootstrap/app.php';

$app->useBootstrapPath($bootstrap);
$app->useStoragePath($storage);

$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$request = Illuminate\Http\Request::capture();
$response = $kernel->handle($request);
$response->send();
$kernel->terminate($request, $response);
