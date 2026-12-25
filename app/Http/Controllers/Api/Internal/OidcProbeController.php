<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal;

use App\Http\Controllers\Controller;
use App\Support\OidcProbe;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Temporary door: answers what OIDC identity this deployment is handed.
 */
final class OidcProbeController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        // Open for the few minutes this door exists: it answers with a shape, never with
        // the token, and it is deleted in the same session it was deployed in.
        return response()->json(OidcProbe::report($request));
    }
}
