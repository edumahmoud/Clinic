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

require $root.'/vendor/autoload.php';

$app = require $root.'/bootstrap/app.php';

$app->useBootstrapPath($bootstrap);
$app->useStoragePath($storage);

$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$request = Illuminate\Http\Request::capture();
$response = $kernel->handle($request);
$response->send();
$kernel->terminate($request, $response);
