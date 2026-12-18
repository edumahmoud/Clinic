<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Membership\Workspace;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Where the caller works: the provider memberships that are theirs, with the roles
 * and capabilities each one currently carries.
 *
 * The web needs this to send a signed-in person to the right place: a patient has no
 * membership, a doctor has one with the doctor role, the reception desk has one with
 * the booking employee role. It answers only for the caller's own user id, and a
 * suspended or revoked membership is listed with its status but carries no grants,
 * because ProviderAccess would refuse every call it makes anyway.
 *
 * The query itself lives in App\Membership\Workspace, so the web screens read the
 * same rows under the same rules instead of a second copy of them.
 */
final class MeMembershipController extends Controller
{
    public function index(Request $request, Workspace $workspace): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return response()->json(['data' => $workspace->forUser((string) $user->id)]);
    }
}
