<?php

declare(strict_types=1);

/*
| One centre, one deployment.
|
| The product is a single clinic's system: the dashboard opens on the centre the
| deployment is for, and nobody picks a clinic from a list. The identifier comes from
| the environment, so the same image serves one centre per deployment and the web
| surface has no platform layer to walk through.
*/

return [
    // The centre this deployment serves. Unset means the workspace keeps its list,
    // which is what a development database without a seeded centre needs.
    'provider_id' => env('CLINIC_PROVIDER_ID', env('PROVIDER_ID')),

    // What the sign-in screen and the shell call it.
    'name' => env('CLINIC_NAME', 'عيادة النور'),
];
