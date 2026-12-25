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
        // The phone itself. Off until a Firebase project's key is in the environment:
        // a deployment without one must not queue a channel it cannot send.
        'push' => (bool) env('NOTIFICATIONS_PUSH', false),
    ],

    /*
    | Firebase Cloud Messaging, for the channel above.
    |
    | The key is a service account's private key, so it is an environment value and never
    | a file in the repository. An environment keeps the PEM's line breaks as the two
    | characters \n, and the sender turns them back into breaks when it signs.
    */
    'fcm' => [
        'project_id' => env('FCM_PROJECT_ID'),
        'client_email' => env('FCM_CLIENT_EMAIL'),
        'private_key' => env('FCM_PRIVATE_KEY'),
        'token_uri' => env('FCM_TOKEN_URI', 'https://oauth2.googleapis.com/token'),
    ],

    'sms' => [
        // The default gateway writes the message to the application log: it needs no
        // credentials and is enough to prove the path, which is what a test run wants.
        'gateway' => env('NOTIFICATIONS_SMS_GATEWAY', 'log'),
    ],
];
