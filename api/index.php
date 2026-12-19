<?php

declare(strict_types=1);
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;

$root = dirname(__DIR__);
$storage = '/tmp/storage';
$bootstrap = '/tmp/bootstrap';

foreach (['framework/views', 'framework/cache', 'framework/sessions', 'logs', 'app/public'] as $dir) {
    $path = $storage.'/'.$dir;

    if (! is_dir($path)) {
        @mkdir($path, 0750, true);
    }
}

if (! is_dir($bootstrap.'/cache')) {
    @mkdir($bootstrap.'/cache', 0750, true);
}

if (! is_file($bootstrap.'/providers.php') && is_file($root.'/bootstrap/providers.php')) {
    @copy($root.'/bootstrap/providers.php', $bootstrap.'/providers.php');
}

require $root.'/vendor/autoload.php';

$app = require $root.'/bootstrap/app.php';

$app->useBootstrapPath($bootstrap);
$app->useStoragePath($storage);

$kernel = $app->make(Kernel::class);
$request = Request::capture();
$response = $kernel->handle($request);
$response->send();
$kernel->terminate($request, $response);
