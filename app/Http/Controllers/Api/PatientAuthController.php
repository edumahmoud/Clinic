<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Auth\PatientLogin;
use App\Auth\PatientLoginRefused;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Patient sign-in with a phone number and a one-time code.
 *
 * No password is created or checked: the phone is proved once, and the token this
 * returns is a token with the `patient` ability - the account's own patient routes,
 * and nothing a clinic screen would accept.
 *
 * The code itself never leaves the server in a response. The one exception is a demo
 * deployment with no SMS provider, where a seeded demo number is answered with the
 * code so the flow can be walked through; that is decided in PatientLogin, from a flag
 * and an allowlist, never from APP_ENV.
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

        try {
            $issued = $this->login->issue($phone);
        } catch (PatientLoginRefused $refused) {
            return $this->refused($refused);
        }

        // The same answer for every number: whether an account exists, and whether it
        // may use this door, are not questions this endpoint answers.
        $payload = [
            'phone' => $phone,
            'expires_in' => $this->login->ttlSeconds(),
            // True only when the provider took the message. A number that may not use
            // this door answers exactly the same, so this is not an oracle either.
            'sent' => $issued['sent'],
        ];

        $demoCode = $this->login->demoCodeFor($issued, $phone);

        if ($demoCode !== null) {
            $payload['demo_code'] = $demoCode;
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

        try {
            $user = $this->login->verify($phone, (string) $data['code']);
        } catch (PatientLoginRefused $refused) {
            return $this->refused($refused);
        }

        if ($user === null) {
            throw ValidationException::withMessages(['code' => 'code_invalid']);
        }

        $patient = $this->login->patientFor($user);

        return response()->json([
            'token' => $user->createToken('patient-portal', ['patient'])->plainTextToken,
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

    private function refused(PatientLoginRefused $refused): JsonResponse
    {
        $body = ['reason' => $refused->reason];

        if ($refused->retryAfter !== null) {
            $body['retry_after'] = $refused->retryAfter;
        }

        return response()->json(
            $body,
            $refused->status,
            $refused->retryAfter === null ? [] : ['Retry-After' => (string) $refused->retryAfter],
        );
    }
}
