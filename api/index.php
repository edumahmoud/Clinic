<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$storage = '/tmp/storage';

foreach (['framework/views', 'framework/cache', 'framework/sessions', 'logs', 'app/public'] as $dir) {
    $path = $storage.'/'.$dir;

    if (! is_dir($path)) {
        @mkdir($path, 0777, true);
    }
}

require $root.'/vendor/autoload.php';

$app = require $root.'/bootstrap/app.php';
$app->useStoragePath($storage);

$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$request = Illuminate\Http\Request::capture();
$response = $kernel->handle($request);
$response->send();
$kernel->terminate($request, $response);
