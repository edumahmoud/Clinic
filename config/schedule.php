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
     | Five minutes is the external clock's own cadence: while that clock is calling the
     | deployment, the console traffic has nothing to add, and the run it triggers would
     | be the same jobs a second time. When the clock goes quiet the interval is what
     | brings the sweep back, so it is a fallback's delay, not a heartbeat.
     */
    'opportunistic_interval_seconds' => (int) env('SCHEDULE_OPPORTUNISTIC_INTERVAL', 300),
];
