<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * What one account wants to be told, per event and per channel.
 *
 * The setting belongs to the account, not the centre: every query is filtered by the
 * signed-in user's own id, so there is no path, parameter or provider that reaches
 * another account's rows. A category with no row reads as its default, which is why
 * the table only grows when somebody actually changes something.
 */
final class NotificationPreferenceController extends Controller
{
    /** The events the system emits today. */
    private const CATEGORIES = [
        'new_booking',
        'visit_checked_in',
        'visit_completed',
        'payment_collected',
        'appointment_reminder',
    ];

    /** The channels that exist today. Email and SMS are not offered until they are built. */
    private const CHANNELS = ['in_app', 'push'];

    /**
     * Where the noise would cost more than it is worth, push stays quiet: a completed
     * visit and a collected payment are things the desk is already looking at. A new
     * booking is the opposite - missing one is the failure that matters.
     */
    private const PUSH_ON = ['new_booking', 'visit_checked_in', 'appointment_reminder'];

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        abort_unless($user instanceof User, 401);

        return response()->json(['preferences' => $this->matrix((string) $user->id)]);
    }

    public function update(Request $request): JsonResponse
    {
        $user = $request->user();

        abort_unless($user instanceof User, 401);

        $data = $request->validate([
            'preferences' => ['required', 'array', 'min:1'],
            'preferences.*.category' => ['required', 'string', 'in:'.implode(',', self::CATEGORIES)],
            'preferences.*.channel' => ['required', 'string', 'in:'.implode(',', self::CHANNELS)],
            'preferences.*.enabled' => ['required', 'boolean'],
        ]);

        $userId = (string) $user->id;
        $now = now();

        /** @var array<int, array<string, mixed>> $rows */
        $rows = [];

        foreach ($data['preferences'] as $preference) {
            $rows[] = [
                'id' => (string) Str::uuid(),
                'user_id' => $userId,
                'category' => (string) $preference['category'],
                'channel' => (string) $preference['channel'],
                'enabled' => (bool) $preference['enabled'],
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        // One row per account, category and channel: a second change replaces the first.
        DB::table('user_notification_preferences')->upsert(
            $rows,
            ['user_id', 'category', 'channel'],
            ['enabled', 'updated_at'],
        );

        return response()->json(['preferences' => $this->matrix($userId)]);
    }

    /**
     * The full matrix: every category against every channel, with the stored answer
     * or the default where nothing is stored.
     *
     * @return array<int, array{category: string, channel: string, enabled: bool}>
     */
    private function matrix(string $userId): array
    {
        $stored = DB::table('user_notification_preferences')
            ->where('user_id', $userId)
            ->get(['category', 'channel', 'enabled']);

        $answers = [];

        foreach ($stored as $row) {
            $answers[(string) $row->category.'|'.(string) $row->channel] = (bool) $row->enabled;
        }

        $matrix = [];

        foreach (self::CATEGORIES as $category) {
            foreach (self::CHANNELS as $channel) {
                $key = $category.'|'.$channel;

                $matrix[] = [
                    'category' => $category,
                    'channel' => $channel,
                    'enabled' => $answers[$key] ?? $this->default($category, $channel),
                ];
            }
        }

        return $matrix;
    }

    private function default(string $category, string $channel): bool
    {
        if ($channel === 'in_app') {
            return true;
        }

        return in_array($category, self::PUSH_ON, true);
    }
}
