<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Scheduling behaviour
|--------------------------------------------------------------------------
|
| Whether a schedule exception must be approved before it affects availability is
| an open product question (Q-08). The decision lives here, in one place: the
| schema stores the state and the workflow reads this flag.
|
| Default: exceptions apply immediately.
|
*/

return [

    'schedule_exceptions_require_approval' => env('SCHEDULE_EXCEPTIONS_REQUIRE_APPROVAL', false),

];
