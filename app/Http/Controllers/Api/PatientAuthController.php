<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Auth\PatientLogin;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Patient sign-in with a phone number and a one-time code.
 *
 * No password is created or checked: the phone is proved once, and the token this
 * returns is the same bearer token every other route accepts.
 */
final class PatientAuthController extends Controller
{
    public function __construct(private readonly PatientLogin $login) {}

    public function requestCode(Request $request): JsonResponse
    {
        $data = $request->validate(['phone' => ['required', 'string', 'max:20']]);

        $phone = $this->login->normalize((string) $data['phone']);

        if ($phone === null) {
            throw ValidationException::withMessages(['phone' => 'phone_invalid']);
        }

        $issued = $this->login->issue($phone);

        $payload = [
            'phone' => $phone,
            'expires_in' => PatientLogin::TTL_MINUTES * 60,
            'sent' => ! app()->isProduction(),
        ];

        // Outside production the code comes back so the flow can be used without an
        // SMS provider; in production it is never returned.
        if (! app()->isProduction()) {
            $payload['code'] = $issued['code'];
        }

        return response()->json($payload);
    }

    public function verifyCode(Request $request): JsonResponse
    {
        $data = $request->validate([
            'phone' => ['required', 'string', 'max:20'],
            'code' => ['required', 'string', 'max:8'],
        ]);

        $phone = $this->login->normalize((string) $data['phone']);

        if ($phone === null) {
            throw ValidationException::withMessages(['phone' => 'phone_invalid']);
        }

        $user = $this->login->verify($phone, (string) $data['code']);

        if ($user === null) {
            throw ValidationException::withMessages(['code' => 'code_invalid']);
        }

        $patient = $this->login->patientFor($user);

        return response()->json([
            'token' => $user->createToken('patient-portal')->plainTextToken,
            'user' => [
                'id' => (string) $user->id,
                'name' => (string) $user->name,
                'phone' => (string) $user->phone,
            ],
            'patient' => $patient === null ? null : [
                'id' => (string) $patient->id,
                'display_name' => (string) $patient->display_name,
            ],
        ]);
    }
}
