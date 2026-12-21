<?php

declare(strict_types=1);

/*
| The launch gates in English.
|
| config/gates.php holds the same sentences; this file is what the API answers when
| the account's own language is English.
*/

return [
    'G-01' => [
        'name' => 'Merchant of record / collection ownership',
        'message' => 'Clinic-direct collection is not enabled: merchant-of-record identity, gateway contracting and refund responsibility need legal and accounting review.',
    ],
    'G-02' => [
        'name' => 'Commission policy',
        'message' => 'Commission assessment is not enabled: the calculation base, issuer, cancellation treatment and collection mechanism are undecided.',
    ],
    'G-03' => [
        'name' => 'Patient record sharing and privacy',
        'message' => 'Prior-history sharing is not enabled: consent wording, proof, retention and lawful-basis mapping need clinical and legal approval.',
    ],
    'G-04' => [
        'name' => 'Dependents and minors',
        'message' => 'Dependent and minor accounts are not enabled: guardian verification, scoped authority and age transition rules are undefined.',
    ],
    'G-05' => [
        'name' => 'Clinical governance',
        'message' => 'Clinical records are not enabled: the clinical lead has not approved the typed facts, terminology and amendment rules.',
    ],
    'G-06' => [
        'name' => 'Appointment and payment transition',
        'message' => 'Booking transitions are not enabled in this environment: the appointment/payment order is decided (the payment is collected before the visit starts) and this deployment has closed the routes.',
    ],
    'G-07' => [
        'name' => 'Capacity targets',
        'message' => 'Capacity claims are not enabled: peak attempts, provider counts, volumes and latency objectives have not been defined or load-tested.',
    ],
];
