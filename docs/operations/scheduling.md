# The schedule, on a host that runs no cron

`routes/console.php` schedules seven commands. Vercel runs none of them on its own, so the
schedule is reached through one guarded door:

- `POST /api/v1/internal/schedule/run` (`app/Http/Controllers/Api/Internal/ScheduleRunController.php`)
- token: `SCHEDULE_RUN_TOKEN`, in `X-Schedule-Token`, `Authorization: Bearer`, or `?token=`
- unset token shuts the door; every command it fires is safe to run twice

Two clocks can call it. Pick one.

## A. Vercel cron (accurate, needs Pro)

`vercel.json` carries a `crons` entry that calls the door every minute. The token goes in
the query because a Vercel cron sets no custom header. Hobby allows one run a day only, so
this option needs Pro.

## B. An outside pinger (works on Hobby)

Any uptime pinger calls the same guarded door every minute, with the token in the header.
Nothing changes in the app. It works on Hobby, but depends on a service outside the
platform and on its own key staying valid.

## What runs today

`.github/workflows/scheduler.yml` is the clock in place now: it calls the same door on a
`*/5 * * * *` schedule. GitHub delays scheduled workflows, and on this repository it fires
every four to seven hours rather than every five minutes - measured on the last six
scheduled runs, 2026-12-30 22:20 through 2027-01-01 03:24, all successful. So the sweep,
the reminders and the no-show closure all run, but hours late.

`app/Http/Middleware/OpportunisticSchedule.php` is the backstop while that is true: it asks
the schedule to run after a staff-console request when the last run is older than the
interval, under a lock in the shared cache store (the database by default, so the lock
holds across instances).
