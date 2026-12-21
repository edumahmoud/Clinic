<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Platform administrator
|--------------------------------------------------------------------------
|
| Platform authority cannot be created over HTTP: no route grants it, and no
| registration can ask for it. The first platform administrator is seeded once, from
| these values, by `php artisan db:seed`.
|
| With either value empty nothing is seeded. There is deliberately no default
| password: a deployment that has not been given credentials does not invent one.
|
*/

return [

    'admin_email' => env('PLATFORM_ADMIN_EMAIL'),

    'admin_password' => env('PLATFORM_ADMIN_PASSWORD'),

    'admin_name' => env('PLATFORM_ADMIN_NAME', 'Platform administrator'),

];
