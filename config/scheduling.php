<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Scheduling behaviour
|--------------------------------------------------------------------------
|
| Decided (Q-08, 18 December 2026): a schedule exception applies immediately.
| There is no admin approval step. The generator honours every exception whose
| `approval_state` is not `rejected`, and this flag stays off.
|
| The flag is kept as the single place that boundary could ever move, so no
| approval workflow gets scattered through the scheduling code. Turning it on
| would be a change to that decision, not a configuration tweak.
|
*/

return [

    'schedule_exceptions_require_approval' => env('SCHEDULE_EXCEPTIONS_REQUIRE_APPROVAL', false),

    // A no-show can only be recorded once the appointment start has passed by this
    // many minutes. The owner sets the real value; the default is the appointment
    // time itself.
    'no_show_grace_minutes' => (int) env('NO_SHOW_GRACE_MINUTES', 0),

];
