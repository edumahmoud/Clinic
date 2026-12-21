<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Launch gates
|--------------------------------------------------------------------------
|
| Every gate in docs/architecture/erd-v2-decisions-and-open-gates.md that still
| needs an owner or legal/clinical decision is represented here. All of them are
| closed by default: a closed gate refuses the request with 503 and a message
| that names what is missing. No product rule lives in this file — only the
| boundary and the switch.
|
| Turning a gate on is the owner's decision, made after the decision it waits for
| is recorded. Nothing else in the codebase needs to change when that happens.
|
*/

return [

    'G-01' => [
        'name' => 'Merchant of record / collection ownership',
        'enabled' => env('GATE_G01_MERCHANT_OF_RECORD', false),
        'message' => 'Clinic-direct collection is not enabled: merchant-of-record identity, gateway contracting and refund responsibility need legal and accounting review.',
    ],

    'G-02' => [
        'name' => 'Commission policy',
        'enabled' => env('GATE_G02_COMMISSION_POLICY', false),
        'message' => 'Commission assessment is not enabled: the calculation base, issuer, cancellation treatment and collection mechanism are undecided.',
    ],

    'G-03' => [
        'name' => 'Patient record sharing and privacy',
        'enabled' => env('GATE_G03_RECORD_SHARING', false),
        'message' => 'Prior-history sharing is not enabled: consent wording, proof, retention and lawful-basis mapping need clinical and legal approval.',
    ],

    'G-04' => [
        'name' => 'Dependents and minors',
        'enabled' => env('GATE_G04_DEPENDENTS', false),
        'message' => 'Dependent and minor accounts are not enabled: guardian verification, scoped authority and age transition rules are undefined.',
    ],

    'G-05' => [
        'name' => 'Clinical governance',
        // The owner's decision to ship clinical entry is recorded, but a gate that ships
        // open by default is not a gate: it opens with GATE_G05_CLINICAL_GOVERNANCE=true,
        // which .env.example sets for local and CI.
        'enabled' => env('GATE_G05_CLINICAL_GOVERNANCE', false),
        'message' => 'Clinical records are not enabled: the clinical lead has not approved the typed facts, terminology and amendment rules.',
    ],

    'G-06' => [
        'name' => 'Appointment and payment transition',
        // Decided by the owner on 19 December 2026: collection first. The order is
        // check-in, collect, start, note, close, and AppointmentLifecycle enforces it -
        // a visit does not start until the ledger says the money for it is in. The
        // switch stays as a kill switch for the transition routes; it is no longer an
        // open question, so docs/execution/OPEN_GATES.md no longer lists it.
        'enabled' => env('GATE_G06_BOOKING_TRANSITIONS', false),
        'message' => 'Booking transitions are not enabled in this environment: the appointment/payment order is decided (the payment is collected before the visit starts) and this deployment has closed the routes.',
    ],

    'G-07' => [
        'name' => 'Capacity targets',
        'enabled' => env('GATE_G07_CAPACITY', false),
        'message' => 'Capacity claims are not enabled: peak attempts, provider counts, volumes and latency objectives have not been defined or load-tested.',
    ],

];
