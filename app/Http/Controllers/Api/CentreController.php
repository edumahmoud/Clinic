<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\Branding;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * One centre, by the code its sign-in page lives at, before anyone has signed in.
 *
 * `/c/{code}` has to draw the centre's own face - its logo, its name, its colour - to
 * somebody who is not signed in yet, so this answers exactly those facts and nothing
 * about its patients, its staff or its money. The code is not the id: it is short, printed
 * on a card and said over the phone. An id still resolves, so a link built before codes
 * existed keeps working.
 */
final class CentreController extends Controller
{
    public function show(string $code): JsonResponse
    {
        $clean = strtolower(trim($code));

        $row = DB::table('providers')
            ->where('public_code', $clean)
            ->orWhere('id', $code)
            ->first(['id', 'public_code', 'name_ar', 'name_en', 'display_name', 'brand_color', 'secondary_color', 'logo_path', 'status', 'slogan']);

        if ($row === null) {
            return response()->json(['message' => 'centre_not_found'], 404);
        }

        $id = (string) $row->id;

        return response()->json([
            'id' => $id,
            'code' => $row->public_code === null ? null : (string) $row->public_code,
            'name_ar' => $row->name_ar === null ? null : (string) $row->name_ar,
            'name_en' => $row->name_en === null ? null : (string) $row->name_en,
            'display_name' => (string) $row->display_name,
            'color' => $row->brand_color === null ? null : (string) $row->brand_color,
            'secondary_color' => $row->secondary_color === null ? null : (string) $row->secondary_color,
            'slogan' => $row->slogan === null ? null : (string) $row->slogan,
            'status' => (string) $row->status,
            // The same address the header draws: the row that holds the bytes, not the
            // older column that an upload stopped writing.
            'logo_url' => Branding::logoUrl($id),
        ]);
    }
}
