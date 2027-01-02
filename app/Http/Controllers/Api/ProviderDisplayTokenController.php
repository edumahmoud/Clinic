<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Authorization\ProviderAccess;
use App\Display\DisplayTokens;
use App\Http\Controllers\Concerns\RecordsAudit;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The links a manager gives the monitors in his branches.
 *
 * One link per screen, scoped to the branch it was made for, shown once when it is made and
 * never again - there is no route that reads a token back, because a route that can read
 * one is a route that can leak one. Revoking a link is per device: the other branch's
 * screen does not notice.
 */
final class ProviderDisplayTokenController extends Controller
{
    use RecordsAudit;

    public function index(Request $request, string $provider, string $branch): JsonResponse
    {
        $this->supervisorOnly($request, $provider);
        $this->branchOf($provider, $branch);

        return response()->json(['tokens' => DisplayTokens::forBranch($provider, $branch)]);
    }

    public function store(Request $request, string $provider, string $branch): JsonResponse
    {
        $this->supervisorOnly($request, $provider);
        $this->branchOf($provider, $branch);

        $data = $request->validate([
            'label' => ['required', 'string', 'min:1', 'max:80'],
        ]);

        /** @var User $user */
        $user = $request->user();

        $issued = DisplayTokens::issue($provider, $branch, trim((string) $data['label']), (string) $user->id);

        // The audit says a link was made, for which branch and device. It cannot say what
        // the link is: the trail would then be a list of keys to the screens.
        $this->audit($request, $provider, 'display_token.issued', 'provider_display_token', $issued['id'], [], [
            'branch_id' => $branch,
            'label' => trim((string) $data['label']),
        ]);

        return response()->json([
            'id' => $issued['id'],
            // Shown once. Nothing anywhere can show it again.
            'token' => $issued['token'],
            'tokens' => DisplayTokens::forBranch($provider, $branch),
        ], 201);
    }

    public function destroy(Request $request, string $provider, string $branch, string $token): JsonResponse
    {
        $this->supervisorOnly($request, $provider);
        $this->branchOf($provider, $branch);

        abort_unless(DisplayTokens::revoke($provider, $token), 404, 'display_token_unknown');

        $this->audit($request, $provider, 'display_token.revoked', 'provider_display_token', $token, [], [
            'branch_id' => $branch,
        ]);

        return response()->json(['tokens' => DisplayTokens::forBranch($provider, $branch)]);
    }

    /**
     * Delete one device's record, rather than marking it revoked.
     *
     * The link stops working either way; the difference is that the list stops carrying
     * a row for a screen that is never coming back.
     */
    public function forget(Request $request, string $provider, string $branch, string $token): JsonResponse
    {
        $this->supervisorOnly($request, $provider);
        $this->branchOf($provider, $branch);

        abort_unless(DisplayTokens::forget($provider, $token), 404, 'display_token_unknown');

        $this->audit($request, $provider, 'display_token.deleted', 'provider_display_token', $token, [], [
            'branch_id' => $branch,
        ]);

        return response()->json(['tokens' => DisplayTokens::forBranch($provider, $branch)]);
    }

    /** Empty the branch's list in one act. The count is returned so the screen can say it. */
    public function forgetAll(Request $request, string $provider, string $branch): JsonResponse
    {
        $this->supervisorOnly($request, $provider);
        $this->branchOf($provider, $branch);

        $gone = DisplayTokens::forgetBranch($provider, $branch);

        $this->audit($request, $provider, 'display_token.deleted_all', 'provider_display_token', $branch, [], [
            'branch_id' => $branch,
            'deleted' => $gone,
        ]);

        return response()->json([
            'deleted' => $gone,
            'tokens' => DisplayTokens::forBranch($provider, $branch),
        ]);
    }

    private function branchOf(string $provider, string $branch): void
    {
        abort_unless(
            DB::table('branches')->where('provider_id', $provider)->where('id', $branch)->exists(),
            404,
            'branch_unknown',
        );
    }

    private function supervisorOnly(Request $request, string $provider): void
    {
        /** @var User $user */
        $user = $request->user();

        abort_unless(
            (new ProviderAccess((string) $user->id))->hasRole($provider, 'provider_supervisor'),
            403,
            'supervisor_required',
        );
    }
}
