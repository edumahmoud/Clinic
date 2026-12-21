<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

/**
 * The signed-in person's own picture, and nobody else's.
 *
 * The header draws it, so the route answers for the account asking: a picture is one
 * person's, and a screen that needs somebody else's has their name to show instead.
 */
final class AccountAvatarController extends Controller
{
    public function show(Request $request): Response
    {
        $user = $request->user();

        abort_unless($user instanceof User, 403);

        $row = DB::table('user_avatars')->where('user_id', (string) $user->id)->first();

        abort_if($row === null, 404);

        /** @var array<string, mixed> $photo */
        $photo = (array) $row;

        return response((string) base64_decode((string) $photo['bytes_base64'], true), 200, [
            'Content-Type' => (string) $photo['mime_type'],
            'Content-Length' => (string) $photo['byte_size'],
            // The URL changes when the picture does, so a cached copy is right - and a
            // day, not a year, is how long a copy outlives the picture being cleared.
            'Cache-Control' => 'private, max-age=86400',
        ]);
    }
}
