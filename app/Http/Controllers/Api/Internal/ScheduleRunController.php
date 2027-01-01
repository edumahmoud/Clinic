<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal;

use App\Booking\UnrecordedVisits;
use App\Http\Controllers\Controller;
use App\Notifications\AppointmentReminders;
use App\Notifications\VisitDayNotices;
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

        // The token arrives in a header when the clock can send one, and in the query when
        // it cannot: a platform cron - Vercel's among them - calls a bare URL and sets no
        // header of its own. Both are the same secret, compared the same way.
        $given = (string) ($request->header('X-Schedule-Token')
            ?: preg_replace('/^Bearer\s+/i', '', (string) $request->header('Authorization', ''))
            ?: $request->query('token', ''));

        if ($expected === '' || ! hash_equals($expected, $given)) {
            abort(403, 'schedule_run_forbidden');
        }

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
