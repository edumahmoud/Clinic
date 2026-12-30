<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal;

use App\Http\Controllers\Controller;
use App\Notifications\AppointmentReminders;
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

        $exitCode = Artisan::call('schedule:run');
        $output = trim(Artisan::output());

        // The scheduler runs its commands as separate processes with their output
        // discarded, so a run that queued nothing and a run that died look the same
        // from outside. The door answers with what the reminder pass itself saw.
        $reminders = null;

        try {
            $reminders = app(AppointmentReminders::class)->sendDue();
        } catch (\Throwable $failure) {
            $reminders = ['error' => $failure::class.': '.$failure->getMessage()];
        }

        return response()->json([
            'ran' => true,
            'exit_code' => $exitCode,
            'output' => $output === '' ? [] : preg_split('/\r\n|\r|\n/', $output),
            'reminders' => $reminders,
        ]);
    }
}
