<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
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

        // The account's own choice, for a browser that has no session yet: a language
        // picked in the settings is the person's, not this device's.
        if (! is_string($locale) || ! in_array($locale, self::SUPPORTED, true)) {
            $user = Auth::guard('web')->user();
            $saved = $user instanceof User ? $user->locale : null;
            $locale = is_string($saved) && in_array($saved, self::SUPPORTED, true) ? $saved : null;
        }

        if (is_string($locale)) {
            app()->setLocale($locale);
        }

        return $next($request);
    }
}
