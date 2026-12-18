<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schedule;

/*
| Console routes. The framework's demo `inspire` command was removed: this
| application ships no decorative commands, and product commands arrive with
| the phase that needs them.
*/

// Holds expire on their own deadline, not when someone next opens a page. The
// command is safe to run twice and safe to run concurrently with itself, so the
// scheduler only has to make sure it runs.
Schedule::command('bookings:release-expired-holds')
    ->everyMinute()
    ->withoutOverlapping();
