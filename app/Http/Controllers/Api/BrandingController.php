<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\Branding;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The centre this deployment serves, before anyone has signed in.
 *
 * A sign-in page belongs to a centre, so it has to know which one: this answers with the
 * name in both languages, the colour its screens take, and where its logo is served. A
 * deployment with no centre yet answers with nulls, and the screen draws the neutral
 * default rather than a name nobody chose.
 *
 * A build belongs to one centre, and it says so: `?provider=<id>` (or the `X-Centre-Id`
 * header) is the centre the phone was built for, and the answer is that centre's face.
 * Naming a centre that does not exist is a 404, not a fallback: drawing the first
 * centre's name and logo on the wrong phone is worse than drawing none. A request that
 * names no centre keeps the older answer - the one centre this deployment serves - so
 * the builds that shipped before the parameter existed keep working.
 */
final class BrandingController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $asked = $request->query('provider');
        $asked = is_string($asked) ? trim($asked) : '';

        if ($asked === '') {
            $header = $request->header('X-Centre-Id');
            $asked = is_string($header) ? trim($header) : '';
        }

        $row = $asked === ''
            ? DB::table('providers')
                ->whereIn('status', ['active', 'pending'])
                ->orderByRaw("case when status = 'active' then 0 else 1 end")
                ->orderBy('created_at')
                ->first(['id', 'name_ar', 'name_en', 'display_name', 'brand_color', 'secondary_color', 'slogan'])
            : DB::table('providers')
                ->where('id', $asked)
                ->first(['id', 'name_ar', 'name_en', 'display_name', 'brand_color', 'secondary_color', 'slogan']);

        if ($asked !== '' && $row === null) {
            return response()->json(['reason' => 'provider_not_found'], 404);
        }

        if ($row === null) {
            return response()->json([
                'provider_id' => null,
                'name_ar' => null,
                'name_en' => null,
                'color' => null,
                'logo_url' => null,
                'logo_transparent_url' => null,
                'pattern_url' => null,
                'slogan' => null,
            ]);
        }

        $id = (string) $row->id;

        return response()->json([
            'provider_id' => $id,
            'name_ar' => $row->name_ar === null ? null : (string) $row->name_ar,
            'name_en' => $row->name_en === null ? null : (string) $row->name_en,
            'display_name' => (string) $row->display_name,
            'color' => $row->brand_color === null ? null : (string) $row->brand_color,
            'secondary_color' => $row->secondary_color === null ? null : (string) $row->secondary_color,
            'slogan' => $row->slogan === null ? null : (string) $row->slogan,
            // Versioned by the bytes, so a changed logo is a changed address.
            // The logo lives in its own row, versioned by the bytes: asking the
            // provider row for a path answered "no logo" for every centre that
            // uploaded one through the settings screen.
            'logo_url' => Branding::logoUrl($id),
            // The copy a coloured surface draws; null when the upload was already
            // transparent and there was nothing to strip.
            'logo_transparent_url' => Branding::logoTransparentUrl($id),
            // The texture the header and the rail repeat over the centre's own colour.
            'pattern_url' => Branding::patternUrl($id),
        ]);
    }
}
