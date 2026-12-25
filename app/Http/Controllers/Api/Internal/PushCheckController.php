<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal;

use App\Http\Controllers\Controller;
use App\Notifications\Push\PushSender;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Temporary door: what phones are registered, and what Firebase answers for the newest.
 *
 * It never returns a token - only how long it is - and it writes nothing.
 */
final class PushCheckController extends Controller
{
    public function __invoke(Request $request, PushSender $sender): JsonResponse
    {
        try {
            return $this->report($request, $sender);
        } catch (\Throwable $error) {
            return response()->json(['error' => $error->getMessage()]);
        }
    }

    private function report(Request $request, PushSender $sender): JsonResponse
    {
        $rows = DB::table('device_tokens')
            ->orderByDesc('last_seen_at')
            ->limit(10)
            ->get(['user_id', 'platform', 'created_at', 'last_seen_at']);

        $tokens = DB::table('device_tokens')->orderByDesc('last_seen_at')->limit(10)->pluck('token')->all();

        $answer = ['tried' => false];

        if ($request->boolean('send') && $tokens !== []) {
            $answer['tried'] = true;

            try {
                $sender->send((string) $tokens[0], 'إتقان', 'اختبار الإشعارات', ['probe' => '1']);
                $answer['sent'] = true;
            } catch (\Throwable $error) {
                $answer['sent'] = false;
                $answer['error'] = $error->getMessage();
            }
        }

        return response()->json([
            'count' => DB::table('device_tokens')->count(),
            'tokens' => array_map(static fn ($row): array => [
                'user' => substr((string) $row->user_id, 0, 8),
                'platform' => (string) $row->platform,
                'created_at' => (string) $row->created_at,
                'last_seen_at' => (string) $row->last_seen_at,
            ], $rows->all()),
            'lengths' => array_map(static fn ($t): int => strlen((string) $t), $tokens),
            'answer' => $answer,
        ]);
    }
}
