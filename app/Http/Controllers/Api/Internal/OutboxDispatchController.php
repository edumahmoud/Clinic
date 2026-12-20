<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal;

use App\Http\Controllers\Controller;
use App\Notifications\OutboxDispatcher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The door that drains the outbox, for a deployment with no scheduler.
 *
 * A serverless deployment has no `schedule:run`, so committed events would never become
 * in-app notifications unless something asks for them. This is that something: an
 * operator, or the platform's cron, presents the shared token and gets one idempotent
 * pass. The same token as the delivery flush, and the same rule: a deployment that sets
 * none keeps the door shut.
 */
final class OutboxDispatchController extends Controller
{
    public function __invoke(Request $request, OutboxDispatcher $dispatcher): JsonResponse
    {
        $expected = (string) config('deliveries.flush_token');
        $given = (string) ($request->header('X-Delivery-Token')
            ?: preg_replace('/^Bearer\s+/i', '', (string) $request->header('Authorization', '')));

        if ($expected === '' || ! hash_equals($expected, $given)) {
            abort(403, 'outbox_dispatch_forbidden');
        }

        return response()->json([
            'dispatched' => $dispatcher->dispatch(max(1, (int) config('deliveries.flush_batch', 200))),
        ]);
    }
}
