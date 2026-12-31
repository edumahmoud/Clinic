<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * The posts that may not reach a route, whatever their grants say.
 *
 * The branch manager runs one branch. The catalogue, its prices and the centre's own
 * settings are the owner's, and the `staff` grant that opens staff management also opens
 * those screens - so the post itself is what is refused here, not a missing capability.
 * A supervisor can hand him every grant and still not hand him the price list.
 *
 * It runs after `provider.access`, so the caller is already a member of the provider.
 */
final class DenyProviderPost
{
    public function handle(Request $request, Closure $next, string $posts): Response
    {
        $providerId = $request->route('provider');

        abort_unless(is_string($providerId) && $providerId !== '', 404);

        $user = $request->user();
        abort_if($user === null, 401);

        $denied = array_values(array_filter(array_map('trim', explode(',', $posts))));

        if ($denied === []) {
            return $next($request);
        }

        $holds = DB::table('provider_memberships')
            ->where('provider_id', $providerId)
            ->where('user_id', (string) $user->id)
            ->where('status', 'active')
            ->whereIn('post', $denied)
            ->exists();

        abort_if($holds, 403, 'هذا الإجراء ليس من صلاحيات مدير الفرع.');

        return $next($request);
    }
}
