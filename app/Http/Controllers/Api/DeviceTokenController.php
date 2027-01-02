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
 * Where a phone says which token its notifications should arrive on.
 *
 * The account is the signed-in one, never a parameter: there is no user id in the body,
 * so no request can register a token against somebody else. A token that signs in again
 * as a different account moves to that account, because the phone now belongs to them.
 *
 * Deleting is the same rule from the other side: only a token this account holds can be
 * removed, and removing one that is not there is not an error - a phone signing out
 * twice is not a failure.
 *
 * Registering a token retires the account's older ones. A reinstalled app and a rotated
 * token both leave their predecessor behind, and the sender reaches every row the account
 * holds - so the same message arrived on the same phone twice. The app registers on every
 * launch, so the phone in the hand is the one that stays.
 */
final class DeviceTokenController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $user = $request->user();

        abort_unless($user instanceof User, 401);

        $data = $request->validate([
            'token' => ['required', 'string', 'max:512'],
            'platform' => ['nullable', 'string', 'in:android,ios,web'],
        ]);

        $now = now();
        $token = trim((string) $data['token']);

        DB::table('device_tokens')->upsert(
            [[
                'id' => (string) Str::uuid(),
                'user_id' => (string) $user->id,
                'token' => $token,
                'platform' => (string) ($data['platform'] ?? 'android'),
                'last_seen_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]],
            ['token'],
            ['user_id', 'platform', 'last_seen_at', 'updated_at'],
        );

        // The account's other tokens go with it: one phone, one token. Without this a
        // rotated token and its predecessor both stayed live, and one notification was
        // sent twice to the same phone.
        DB::table('device_tokens')
            ->where('user_id', (string) $user->id)
            ->where('token', '<>', $token)
            ->delete();

        return response()->json(['registered' => true], 201);
    }

    public function destroy(Request $request): JsonResponse
    {
        $user = $request->user();

        abort_unless($user instanceof User, 401);

        $data = $request->validate([
            'token' => ['required', 'string', 'max:512'],
        ]);

        DB::table('device_tokens')
            ->where('user_id', (string) $user->id)
            ->where('token', trim((string) $data['token']))
            ->delete();

        return response()->json(['registered' => false]);
    }
}
