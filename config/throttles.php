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

    // TESTING VALUES, NOT THE SAFE ONES. The demo period raised the two self-registration
    // budgets (10 per number, 30 per address, per hour) because the owner was walking the
    // flow by hand and the safe ceilings stopped him. They go back to 3 and 5 before real
    // use: see the open todo that restores them.
    'patient_register_ip_per_hour' => (int) env('PATIENT_REGISTER_IP_PER_HOUR', 30),
    'patient_register_number_per_hour' => (int) env('PATIENT_REGISTER_NUMBER_PER_HOUR', 10),

    // Sign-in codes one number may ask for per hour, and the gap between two asks.
    // TESTING VALUE: 20, not the safe 5. A patient who is testing the code door asks
    // again every minute, and five in an hour stopped him mid-flow.
    'patient_codes_per_hour' => (int) env('PATIENT_CODES_PER_HOUR', 20),
    'patient_resend_cooldown_seconds' => (int) env('PATIENT_RESEND_COOLDOWN_SECONDS', 60),
];
