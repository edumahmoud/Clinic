<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Online payment gateway
|--------------------------------------------------------------------------
|
| Which driver moves money, and the credentials it needs. The driver is a class
| behind App\Payments\Gateway\PaymentGateway; switching it is configuration, not
| a code change.
|
| `test` is the sandbox driver: it needs no keys, produces a checkout link that
| goes nowhere, and accepts webhooks signed with a shared secret, so the whole
| path is provable in CI. `paymob` is the live driver and does nothing without
| the owner's keys.
|
| Nothing here opens the feature. The routes that start an online payment sit
| behind the G-01 gate (merchant of record), which is closed until the owner
| records that decision and sets the flag.
|
| Replay protection is not a clock: it is the provider's own event id, which is
| unique in online_payment_webhook_events and is the ledger's idempotency key.
|
*/

return [

    'driver' => env('PSP_DRIVER', 'test'),

    'drivers' => [

        'test' => [
            // The shared secret the sandbox driver signs its webhooks with. It is
            // not a credential: it protects nothing but the test path.
            'secret' => env('PSP_TEST_SECRET', 'clinicflow-test-gateway'),
            'checkout_url' => env('PSP_TEST_CHECKOUT_URL', 'https://sandbox.invalid/checkout'),
        ],

        'paymob' => [
            'base_url' => env('PAYMOB_BASE_URL', 'https://accept.paymob.com'),
            // The secret key from the Paymob dashboard, sent as `Authorization: Token <key>`.
            'secret_key' => env('PAYMOB_SECRET_KEY'),
            // The public key is what the unified checkout page is opened with.
            'public_key' => env('PAYMOB_PUBLIC_KEY'),
            // One integration id per payment method; card is the first one.
            'integration_id' => env('PAYMOB_INTEGRATION_ID'),
            'hmac_secret' => env('PAYMOB_HMAC_SECRET'),
            // The checkout host follows the merchant's country.
            'checkout_url' => env('PAYMOB_CHECKOUT_URL', 'https://eg.checkout.paymob.com'),
        ],

    ],
];
