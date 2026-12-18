<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Provider behaviour
|--------------------------------------------------------------------------
|
| `self_activation` lets a provider move its own status. It exists so a local or
| CI environment can make a clinic bookable without a platform console; production
| leaves it off and the status change belongs to whoever verifies providers.
|
*/

return [
    'self_activation' => env('PROVIDER_SELF_ACTIVATION', false),
];
