<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * Whether this deployment has anybody in it yet.
 *
 * A deployment with no account has no way in: the sign-in screen would ask for an
 * address and a password that were never created. This route is the one thing a fresh
 * install may ask, and it answers a single boolean - how many accounts exist, and who
 * they are, is not a fact a public route reports.
 */
final class SetupController extends Controller
{
    public function status(): JsonResponse
    {
        return response()->json(['needs_setup' => ! User::query()->exists()]);
    }
}
