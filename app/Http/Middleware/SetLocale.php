<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The language the person picked, applied to the request that follows.
 *
 * The switch stores the choice in the session; without this the choice is remembered and
 * never used, which is a switch that does nothing. Three locales exist, so anything else in
 * the session is ignored rather than trusted.
 */
final class SetLocale
{
    /** @var array<int, string> */
    public const SUPPORTED = ['ar', 'ar-EG', 'en'];

    public function handle(Request $request, Closure $next): Response
    {
        $locale = $request->hasSession() ? $request->session()->get('locale') : null;

        if (is_string($locale) && in_array($locale, self::SUPPORTED, true)) {
            app()->setLocale($locale);
        }

        return $next($request);
    }
}
