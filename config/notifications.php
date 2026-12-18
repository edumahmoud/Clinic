<?php

declare(strict_types=1);

/*
| How a notification leaves the system.
|
| In-app is always on: it is the notification row the API serves. Email and SMS are
| switched per channel, because a clinic may run for a while on in-app only, and a
| deployment without SMS credentials must be able to say so in configuration rather
| than fail at the first event.
*/

return [
    'channels' => [
        'in_app' => (bool) env('NOTIFICATIONS_IN_APP', true),
        'email' => (bool) env('NOTIFICATIONS_EMAIL', false),
        'sms' => (bool) env('NOTIFICATIONS_SMS', false),
    ],

    'sms' => [
        // The default gateway writes the message to the application log: it needs no
        // credentials and is enough to prove the path, which is what a test run wants.
        'gateway' => env('NOTIFICATIONS_SMS_GATEWAY', 'log'),
    ],
];
