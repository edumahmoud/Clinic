<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal;

use App\Booking\UnrecordedVisits;
use App\Http\Controllers\Controller;
use App\Notifications\AppointmentReminders;
use App\Notifications\VisitDayNotices;
use App\Support\ScheduleSweep;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;

/**
 * The door that runs the deployment's schedule, called from outside any request.
 *
 * The application schedules five commands every minute - the expired-hold sweep, the
 * reminders, the outbox that turns a committed event into an in-app notification, the
 * delivery flush and the idempotency prune - and a serverless host runs no cron, so
 * `schedule:run` is reached the only way a serverless deployment can reach it: an
 * authenticated HTTP call from a clock that lives outside the platform.
 *
 * The token is the whole authorisation, exactly as the flush door beside it: an unset
 * token keeps the door shut, because a door that makes the server work must never be
 * open by default. Every command `schedule:run` fires is safe to run twice, so a
 * retried call costs nothing.
 */
final class ScheduleRunController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $expected = (string) config('deliveries.schedule_token');
        $given = (string) ($request->header('X-Schedule-Token')
            ?: preg_replace('/^Bearer\s+/i', '', (string) $request->header('Authorization', '')));

        if ($expected === '' || ! hash_equals($expected, $given)) {
            abort(403, 'schedule_run_forbidden');
        }

        // This door and the console's own traffic are the same clock, and only one of
        // them should drive it. The door marks the run here, before the work, so the
        // sweep that rides on console requests stays quiet for its interval instead of
        // running the same jobs again a minute later. The mark never makes this door
        // skip: the clock is the one that has to fire, and a console request that took
        // the mark must not be able to silence it.
        app(ScheduleSweep::class)->markRunning(time());

        $exitCode = Artisan::call('schedule:run');
        $output = trim(Artisan::output());

        // The scheduler runs its commands as separate processes, and this host freezes
        // the invocation once it has answered: the child is cut before it finishes, so
        // a pass that writes rows writes none and still reads DONE. The three passes
        // whose work is a row - the reminder, the day notice, the visit nobody recorded
        // - therefore run here, inside the request, where they are allowed to finish.
        // Each is safe to run twice: the row it writes is what stops the second one.
        $ran = [];

        foreach ([
            'reminders' => AppointmentReminders::class,
            'day_notices' => VisitDayNotices::class,
        ] as $name => $pass) {
            try {
                $ran[$name] = app($pass)->sendDue();
            } catch (\Throwable $failure) {
                $ran[$name] = ['error' => $failure::class.': '.$failure->getMessage()];
            }
        }

        try {
            $ran['unrecorded'] = app(UnrecordedVisits::class)->closeDue();
        } catch (\Throwable $failure) {
            $ran['unrecorded'] = ['error' => $failure::class.': '.$failure->getMessage()];
        }

        return response()->json([
            'ran' => true,
            'exit_code' => $exitCode,
            'output' => $output === '' ? [] : preg_split('/\r\n|\r|\n/', $output),
        ] + $ran);
    }
}
