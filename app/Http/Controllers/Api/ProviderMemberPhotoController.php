<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

/**
 * A member of staff's face, for the team list.
 *
 * The picture is the account's own, kept in its row; this route is how a manager sees a
 * colleague's face without being that colleague. It is not public: the caller has to hold
 * the staff capability on this centre, which is the same grant the list itself asks for.
 */
final class ProviderMemberPhotoController extends Controller
{
    public function show(string $provider, string $membership): Response
    {
        // Scoped by provider: a membership identifier from another centre is a 404, not
        // somebody else's face.
        $userId = DB::table('provider_memberships')
            ->where('id', $membership)
            ->where('provider_id', $provider)
            ->value('user_id');

        abort_if(! is_string($userId) || $userId === '', 404);

        // The account's own upload writes `user_photos`; the centre's upload writes
        // `user_avatars`. Either is this person's face.
        $row = DB::table('user_photos')->where('user_id', $userId)->first()
            ?? DB::table('user_avatars')->where('user_id', $userId)->first();

        abort_if($row === null, 404);

        /** @var array<string, mixed> $photo */
        $photo = (array) $row;

        return response((string) base64_decode((string) $photo['bytes_base64'], true), 200, [
            'Content-Type' => (string) $photo['mime_type'],
            'Content-Length' => (string) $photo['byte_size'],
            // Private, like the account's own picture: a colleague's face is not for a
            // cache between the browser and the clinic's own staff.
            'Cache-Control' => 'private, max-age=86400',
        ]);
    }
}
