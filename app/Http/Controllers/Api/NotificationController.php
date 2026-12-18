<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The signed-in user's own inbox. Nothing here takes a user id from the client:
 * every query is scoped to the authenticated account, so one person cannot read or
 * clear another person's notifications.
 */
final class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $userId = $this->user($request);
        $perPage = min(50, max(1, (int) $request->query('per_page', '20')));
        $unreadOnly = $request->boolean('unread');

        // Ordered by when the event happened, not when it was delivered: two
        // notifications written by the same sweep would otherwise come back in an
        // arbitrary order.
        $page = DB::table('notifications as n')
            ->join('outbox_events as e', 'e.id', '=', 'n.outbox_event_id')
            ->where('n.user_id', $userId)
            ->when($unreadOnly, static fn ($query) => $query->whereNull('n.read_at'))
            ->orderByDesc('e.occurred_at')
            ->orderByDesc('n.created_at')
            ->paginate($perPage, ['n.*']);

        return response()->json([
            'data' => array_map(static function (object $row): array {
                /** @var array<string, mixed> $notification */
                $notification = (array) $row;

                return [
                    'id' => (string) $notification['id'],
                    'event_type' => (string) $notification['event_type'],
                    'provider_id' => $notification['provider_id'],
                    'payload' => json_decode((string) $notification['payload'], true),
                    'read_at' => $notification['read_at'],
                    'created_at' => $notification['created_at'],
                ];
            }, $page->items()),
            'meta' => [
                'total' => $page->total(),
                'per_page' => $page->perPage(),
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'unread' => DB::table('notifications')->where('user_id', $userId)->whereNull('read_at')->count(),
            ],
        ]);
    }

    public function markRead(Request $request, string $notification): JsonResponse
    {
        $userId = $this->user($request);

        $exists = DB::table('notifications')
            ->where('user_id', $userId)
            ->where('id', $notification)
            ->exists();

        if ($exists === false) {
            return response()->json(['reason' => 'notification_not_found'], 404);
        }

        $updated = DB::table('notifications')
            ->where('user_id', $userId)
            ->where('id', $notification)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return response()->json([
            'id' => $notification,
            'read_at' => DB::table('notifications')->where('id', $notification)->value('read_at'),
            'changed' => $updated > 0,
        ]);
    }

    public function markAllRead(Request $request): JsonResponse
    {
        $userId = $this->user($request);

        $marked = DB::table('notifications')
            ->where('user_id', $userId)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return response()->json(['marked' => $marked]);
    }

    private function user(Request $request): string
    {
        $user = $request->user();

        abort_unless($user instanceof User, 401);

        return $user->id;
    }
}
