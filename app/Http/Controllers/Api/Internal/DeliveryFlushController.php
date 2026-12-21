<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal;

use App\Auth\PatientCodeDispatcher;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The door that drains the outbox, called from outside any patient's request.
 *
 * The token is the whole authorisation: a deployment that sets none keeps the door
 * shut, because a door that makes the server send messages must never be open by
 * default. The platform's cron presents the token as a bearer, and an operator can
 * present it as `X-Delivery-Token`; either way the flush is the same idempotent pass.
 */
final class DeliveryFlushController extends Controller
{
    public function __invoke(Request $request, PatientCodeDispatcher $dispatcher): JsonResponse
    {
        $expected = (string) config('deliveries.flush_token');
        $given = (string) ($request->header('X-Delivery-Token')
            ?: preg_replace('/^Bearer\s+/i', '', (string) $request->header('Authorization', '')));

        if ($expected === '' || ! hash_equals($expected, $given)) {
            abort(403, 'delivery_flush_forbidden');
        }

        $batch = max(1, (int) config('deliveries.flush_batch', 20));

        return response()->json([
            'flushed' => $dispatcher->flush(0, $batch),
            // What the provider said later about messages it had already accepted: a
            // number that is not on WhatsApp is only answered for after the send.
            'rechecked' => $dispatcher->recheck(120, $batch),
        ]);
    }
}
