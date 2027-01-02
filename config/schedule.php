<?php

declare(strict_types=1);

return [
    /*
     | The schedule runs on the console's own traffic.
     |
     | The deployment is serverless, so `routes/console.php` only runs when something
     | outside asks it to, and the clock that does - a GitHub workflow - fires every few
     | hours rather than every five minutes. With this on, an ordinary request from the
     | staff console dispatches `schedule:run` after its response, at most once per
     | interval, so the hold sweep and the reminders keep to their minute while anyone is
     | working. The external clock stays as the floor for a quiet night.
     */
    'opportunistic' => env('SCHEDULE_OPPORTUNISTIC', true),

    /*
     | How stale the last run may be before a request dispatches another, in seconds.
     |
     | A minute matches the schedule's own cadence; lowering it only adds load, because
     | the commands are `withoutOverlapping` and `everyMinute` themselves. The external
     | clock's door marks each of its own runs in the same store, so the minute after a
     | clock run is quiet and the two never dispatch the same jobs together.
     */
    'opportunistic_interval_seconds' => (int) env('SCHEDULE_OPPORTUNISTIC_INTERVAL', 60),
];
