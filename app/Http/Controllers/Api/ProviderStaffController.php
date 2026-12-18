<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\AddProviderMemberRequest;
use App\Http\Requests\UpdateProviderMemberRequest;
use App\Models\User;
use App\Services\ProviderStaff;
use App\Services\StaffRefused;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Who works at this provider, and with what role.
 *
 * Reaching any method means the caller is an active member (`provider.access`) and
 * an active supervisor (`provider.staff`). What remains is the pair of invariants
 * the service enforces: no self-granting, and no provider left without a
 * supervisor.
 */
final class ProviderStaffController extends Controller
{
    public function __construct(private readonly ProviderStaff $staff) {}

    public function index(string $provider): JsonResponse
    {
        return response()->json(['data' => $this->staff->members($provider)]);
    }

    public function store(AddProviderMemberRequest $request, string $provider): JsonResponse
    {
        $actor = $this->user($request);

        return $this->attempt(fn (): JsonResponse => response()->json(
            $this->staff->add($provider, $actor, $request->validated()),
            201
        ));
    }

    public function update(UpdateProviderMemberRequest $request, string $provider, string $membership): JsonResponse
    {
        $actor = $this->user($request);

        return $this->attempt(fn (): JsonResponse => response()->json(
            $this->staff->update($provider, $membership, $actor, $request->validated())
        ));
    }

    public function suspend(Request $request, string $provider, string $membership): JsonResponse
    {
        $actor = $this->user($request);

        return $this->attempt(fn (): JsonResponse => response()->json(
            $this->staff->suspend($provider, $membership, $actor)
        ));
    }

    public function activate(Request $request, string $provider, string $membership): JsonResponse
    {
        $actor = $this->user($request);

        return $this->attempt(fn (): JsonResponse => response()->json(
            $this->staff->activate($provider, $membership, $actor)
        ));
    }

    private function user(Request $request): string
    {
        $user = $request->user();

        abort_unless($user instanceof User, 401);

        return $user->id;
    }

    private function attempt(callable $work): JsonResponse
    {
        try {
            return $work();
        } catch (StaffRefused $refused) {
            return response()->json(['reason' => $refused->reason], $refused->status);
        }
    }
}
