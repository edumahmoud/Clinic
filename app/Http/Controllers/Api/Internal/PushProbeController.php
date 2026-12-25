<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal;

use App\Http\Controllers\Controller;
use App\Notifications\Push\PushSender;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Temporary door: sends one push through the real sender and says what Firebase answered.
 *
 * It carries no token of its own and writes nothing: the answer is the whole point, and it
 * is removed in the same session it was deployed in.
 */
final class PushProbeController extends Controller
{
    public function __invoke(Request $request, PushSender $sender): JsonResponse
    {
        $token = (string) $request->input('token', '');

        if ($token === '') {
            return response()->json(['sent' => false, 'error' => 'no_token'], 422);
        }

        try {
            $sender->send($token, 'إتقان', 'اختبار الإشعارات', ['probe' => '1']);

            return response()->json(['sent' => true]);
        } catch (\Throwable $error) {
            return response()->json([
                'sent' => false,
                'error' => $error->getMessage(),
            ]);
        }
    }
}
