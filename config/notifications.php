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
    | No key is stored: this deployment proves itself with the OIDC identity Vercel hands
    | every invocation, exchanges it for a federated Google token and asks IAM to let it
    | act as the sending service account. What configuration holds is therefore the
    | address of that trust - the workload identity provider and the account - and
    | nothing secret.
    */
    'fcm' => [
        'project_id' => env('FCM_PROJECT_ID'),
        'service_account' => env('FCM_SERVICE_ACCOUNT'),
        'wif_audience' => env('FCM_WIF_AUDIENCE'),
    ],

    'sms' => [
        // The default gateway writes the message to the application log: it needs no
        // credentials and is enough to prove the path, which is what a test run wants.
        'gateway' => env('NOTIFICATIONS_SMS_GATEWAY', 'log'),
    ],
];
