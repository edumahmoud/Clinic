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

// The doors send their own codes, so anything still waiting here is a message a
// request could not finish. This is the net under it, and the line that makes a delay
// visible instead of silent.
Schedule::command('deliveries:flush')
    ->everyMinute()
    ->withoutOverlapping();

// Committed events become in-app notifications within a minute. The row is the
// record of the change; this only decides when it is read out.
Schedule::command('outbox:dispatch')
    ->everyMinute()
    ->withoutOverlapping();

// A replayable key lives 90 days; after that the row is dead weight.
Schedule::command('idempotency:prune')
    ->daily()
    ->withoutOverlapping();

// A patient hears about their visit before it happens: once a day before and once two
// hours before, unless the centre chose another rhythm. The rows the command writes are
// what keep it to once.
Schedule::command('appointments:send-reminders')
    ->everyMinute()
    ->withoutOverlapping();

// The visit is today: once, on the morning of the visit, in the branch's own clock. The
// row the command writes is what keeps it to once.
Schedule::command('appointments:send-day-notices')
    ->everyTenMinutes()
    ->withoutOverlapping();

// The visit ended and nobody said what happened: after the centre's own window, the
// platform records that nobody said the patient came. Driven by the stored times, so a
// late or repeated run closes a visit once.
Schedule::command('appointments:close-unrecorded')
    ->everyTenMinutes()
    ->withoutOverlapping();
