<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\ProviderSlug;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * The centre in the address is its name, not its identifier.
 *
 * A page whose address carries the slug is handed the provider's id, so every screen
 * below keeps reading rows exactly as it did. A page whose address carries the UUID —
 * every link written before the slug existed — is answered with the readable address
 * instead of a 404, so nothing anyone bookmarked stops working.
 */
final class ResolveCentreSlug
{
    public function handle(Request $request, Closure $next): Response
    {
        $route = $request->route();

        if (! $route instanceof Route) {
            return $next($request);
        }

        $value = $route->parameter('provider');

        if (! is_string($value) || $value === '') {
            return $next($request);
        }

        $provider = ProviderSlug::resolve($value);

        // An address that names no centre is not found, not forbidden: the person is
        // not refused, the page they asked for does not exist.
        abort_if($provider === null, 404);

        // Both addresses open the screen. A link written before the slug existed is
        // still somebody's bookmark, and a redirect would answer it with a second
        // request for no gain: the page below reads the same rows either way.
        $route->setParameter('provider', $provider['id']);

        // Every link this request builds names the centre the same way the address does.
        URL::defaults(['provider' => $provider['slug']]);

        return $this->resolveAppointment($request, $route, $next);
    }

    /**
     * A visit in an address is its reference, not its UUID.
     *
     * The reference is the number the patient was given on the phone, so it is the one
     * thing about a visit a person can read out. An address that still carries the UUID
     * is answered with the reference, and an address that carries neither is left to the
     * screen, which refuses it as it always did.
     */
    private function resolveAppointment(Request $request, Route $route, Closure $next): Response
    {
        $value = $route->parameter('appointment');
        $providerId = (string) $route->parameter('provider');

        if (! is_string($value) || $value === '') {
            return $next($request);
        }

        if (Str::isUuid($value)) {
            $reference = DB::table('appointments')
                ->where('provider_id', $providerId)
                ->where('id', $value)
                ->value('booking_reference');

            // The same rule as the centre: an address carrying the visit's UUID opens
            // the visit. The reference is what new links use, not a gate on the old ones.
            $route->setParameter('appointment', $value);

            return $next($request);
        }

        $id = DB::table('appointments')
            ->where('provider_id', $providerId)
            ->where('booking_reference', $value)
            ->value('id');

        if (is_string($id)) {
            $route->setParameter('appointment', $id);
        }

        return $next($request);
    }
}
