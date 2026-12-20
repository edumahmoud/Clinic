<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Three languages, one switch: the choice is remembered in the session and the page the
 * person was on is where they stay.
 */
final class LocaleController extends Controller
{
    /** @var array<int, string> */
    public const SUPPORTED = ['ar', 'ar-EG', 'en'];

    public function __invoke(Request $request, string $locale): RedirectResponse
    {
        abort_unless(in_array($locale, self::SUPPORTED, true), 404);

        $request->session()->put('locale', $locale);

        return redirect()->back(fallback: route('app.home'));
    }
}
