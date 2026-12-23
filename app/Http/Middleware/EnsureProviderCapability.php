<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Authorization\ProviderAccess;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Route guard for one provider capability: `provider.capability:finance`.
 *
 * A member of the provider is not enough - money and the appointment flow need the
 * capability that names them. The supervisor holds every capability by role.
 *
 * The argument may name more than one capability, comma-separated: a route the desk and
 * the phone line both reach is one route that accepts either grant, and each of them is
 * still checked on its own branch.
 */
final class EnsureProviderCapability
{
    public function handle(Request $request, Closure $next, string ...$capabilities): Response
    {
        $providerId = $request->route('provider');

        abort_unless(is_string($providerId) && $providerId !== '', 404);

        $branchId = $this->branchId($request);
        // Route middleware arguments are comma-separated in the route and arrive here
        // as separate arguments. Reading only the first one silently ignored the rest:
        // `operations,booking` then meant operations alone, and a phone-line member was
        // refused a list the route had opened to them.
        $wanted = array_values(array_filter(
            array_map('trim', $capabilities),
            static fn (string $one): bool => $one !== '',
        ));

        foreach ($wanted as $one) {
            if (Gate::allows('provider_capability', [$providerId, $one, $branchId])) {
                return $next($request);
            }
        }

        // A grant that names a branch is a grant for that branch, so a request that
        // names none is refused for a reason the client can act on.
        $userId = $request->user()?->getAuthIdentifier();

        if ($branchId === null && is_string($userId)
            && array_filter($wanted, static fn (string $one): bool => (new ProviderAccess($userId))->hasCapabilityOnAnyBranch($providerId, $one)) !== []) {
            return response()->json([
                'message' => 'This capability is granted per branch: name the branch.',
                'reason' => 'branch_scope_required',
            ], 403);
        }

        abort(403);
    }

    /**
     * The branch the request is about, when it names one: a query parameter or a body
     * field. A grant made for one branch is never checked against another.
     */
    private function branchId(Request $request): ?string
    {
        $branchId = $request->query('branch_id') ?? $request->input('branch_id');

        return is_string($branchId) && Str::isUuid($branchId) ? $branchId : null;
    }
}
