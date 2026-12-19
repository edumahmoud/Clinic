<?php

declare(strict_types=1);

/*
| How often the credential doors may be knocked on.
|
| Every value here has a safe default; none of them is the safety itself. The counters
| and the keys they use stay where they are - this only moves the ceiling into the
| environment, so a demo period can raise it without a code change and put it back
| before real use.
*/

return [
    // Every auth route: register, the code request, the code check, password sign-in.
    'auth_per_minute' => (int) env('AUTH_THROTTLE_PER_MINUTE', 10),

    // Self-registration, per client address, in a fifteen-minute window.
    'patient_register_per_hour' => (int) env('PATIENT_REGISTER_PER_HOUR', 5),

    // The same door, per client address, per hour - the second of the two budgets.
    'patient_register_ip_per_hour' => (int) env('PATIENT_REGISTER_IP_PER_HOUR', 5),

    // Registrations one number may start per hour.
    'patient_register_number_per_hour' => (int) env('PATIENT_REGISTER_NUMBER_PER_HOUR', 3),

    // Sign-in codes one number may ask for per hour, and the gap between two asks.
    'patient_codes_per_hour' => (int) env('PATIENT_CODES_PER_HOUR', 5),
    'patient_resend_cooldown_seconds' => (int) env('PATIENT_RESEND_COOLDOWN_SECONDS', 60),
];
