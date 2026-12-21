<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

/**
 * The registration door that is no longer a door.
 *
 * `POST auth/register` made an account from a name, an address and a password. Nothing
 * proved the address belonged to the person typing it, and the account it made was not a
 * patient: it had no number, so it could not use the door a patient signs in with, and it
 * was not staff, so it could not work in a centre. It existed and signed into nothing.
 *
 * A patient's account is made by their number, which proves itself with a code
 * (`auth/patient/register` and its verify step). Staff accounts are made by the setup door
 * or by an invitation inside the panel. This route stays in place, answering 410 and
 * naming the door that replaced it, so a client built against the old one is told what to
 * do instead of reading a 404 as a server fault.
 */
final class ClosedRegistrationController extends Controller
{
    public function __invoke(): JsonResponse
    {
        return response()->json([
            'reason' => 'registration_closed',
            'message' => __('errors.auth.registration_closed'),
            'use' => 'auth/patient/register',
        ], 410);
    }
}
