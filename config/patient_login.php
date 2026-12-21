<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Patient sign-in
|--------------------------------------------------------------------------
|
| A patient signs in with a phone number and a one-time code. The code is a
| credential: it is never returned to a client and never written to a log.
|
| The one exception is a demo deployment, where no SMS provider is connected
| yet and the flow has to be usable. That is its own flag, not a side effect of
| APP_ENV: a staging or production deployment cannot switch it on by leaving
| APP_ENV at its default, and even with the flag on, only the numbers named in
| `demo_phones` are ever answered with a code. An empty allowlist means the
| flag does nothing.
|
*/

return [

    // Show the code in the response and on the screen. Demo deployments only.
    'demo' => (bool) env('PATIENT_LOGIN_DEMO', false),

    // The numbers the demo may answer for: the seeded demo patients, comma
    // separated, local or international form.
    'demo_phones' => (string) env('PATIENT_LOGIN_DEMO_PHONES', ''),

    // How long a code lives.
    //
    // Ten minutes, not five: the code travels over WhatsApp, and a message that
    // arrives at minute six was dead before the patient could type it. The attempt
    // limit is what protects the code, not its lifetime - the same five wrong guesses
    // against a ten-minute code are the same five guesses.
    'ttl_minutes' => (int) env('PATIENT_CODE_TTL_MINUTES', 10),

    // Six digits: a four-digit code is a 10,000-guess space, which is not a
    // credential on a login endpoint that anyone can reach.
    'code_digits' => 6,

    // Wrong guesses accepted against one code.
    'max_attempts_per_code' => 5,

    // Wrong guesses accepted for one phone per hour, across reissues: a new
    // code must not hand the attacker a fresh budget.
    'max_attempts_per_phone' => 10,

    // One code per phone per minute: the resend button is a request for an SMS to a
    // stranger's phone, not a free action. The hourly ceiling lives in
    // config/throttles.php as patient_codes_per_hour, which is the one that is read.
    'resend_cooldown_seconds' => 60,

];
