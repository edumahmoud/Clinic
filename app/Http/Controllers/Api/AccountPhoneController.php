<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Auth\CodeRefusal;
use App\Auth\PatientLogin;
use App\Auth\PatientLoginRefused;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * The number on the signed-in account, proved by a code before it is kept.
 *
 * An account made on the setup screen carries whatever number its founder typed, and
 * nothing has proved that number belongs to them: a typo would send every later code to a
 * stranger. So the number is written when the code comes back, not when it is typed - the
 * same order a patient's registration follows, through the same door and the same
 * dispatcher, and with the same limits: one code a minute per number, five an hour, six
 * digits that die in minutes and are spent once.
 */
final class AccountPhoneController extends Controller
{
    public function __construct(private readonly PatientLogin $login) {}

    /** What the account holds now, and whether it has proved itself. */
    public function show(Request $request): JsonResponse
    {
        $user = $request->user();

        abort_unless($user instanceof User, 401);

        return response()->json([
            'phone' => $user->phone === null ? null : (string) $user->phone,
            'verified' => $user->phone_verified_at !== null,
        ]);
    }

    /**
     * Send a code to the number the account wants to hold.
     *
     * The number is not stored here: it is remembered on the code row, and only the code
     * that comes back moves it onto the account. A typo therefore costs a code, not the
     * account's identity.
     */
    public function send(Request $request): JsonResponse
    {
        $user = $request->user();

        abort_unless($user instanceof User, 401);

        $data = $request->validate(['phone' => ['required', 'string', 'max:20']]);

        $phone = $this->login->normalize((string) $data['phone']);

        if ($phone === null) {
            throw ValidationException::withMessages(['phone' => __('errors.patient.phone_invalid')]);
        }

        $taken = User::query()
            ->where('phone', $phone)
            ->where('id', '<>', (string) $user->id)
            ->exists();

        if ($taken) {
            throw ValidationException::withMessages(['phone' => __('errors.patient.phone_taken')]);
        }

        try {
            $issued = $this->login->issuePhoneChange($user, $phone);
        } catch (PatientLoginRefused $refused) {
            return response()->json([
                'reason' => $refused->reason,
                'message' => CodeRefusal::message($refused->reason),
                'retry_after' => $refused->retryAfter,
            ], $refused->status);
        }

        $payload = [
            'phone' => $phone,
            'sent' => $issued['sent'],
            'delivery' => $issued['sent'] ? 'sent' : 'failed',
            'expires_in' => $this->login->ttlSeconds(),
        ];

        // A demo deployment with no provider answers with the code, for the numbers it is
        // allowed to answer for - the same exception the patient's door makes.
        $demo = $this->login->demoCodeFor($issued, $phone);

        if ($demo !== null) {
            $payload['demo_code'] = $demo;
        }

        return response()->json($payload, $issued['sent'] ? 200 : 502);
    }

    /** The code that proves the number, and the number it moves onto the account. */
    public function verify(Request $request): JsonResponse
    {
        $user = $request->user();

        abort_unless($user instanceof User, 401);

        $data = $request->validate([
            'phone' => ['required', 'string', 'max:20'],
            'code' => ['required', 'string', 'size:6'],
        ]);

        $phone = $this->login->normalize((string) $data['phone']);

        if ($phone === null) {
            throw ValidationException::withMessages(['phone' => __('errors.patient.phone_invalid')]);
        }

        if (! $this->login->confirmPhoneChange($user, $phone, (string) $data['code'])) {
            return response()->json([
                'reason' => 'code_invalid',
                'message' => __('errors.code.code_invalid'),
                'verified' => false,
            ], 422);
        }

        return response()->json([
            'phone' => $phone,
            'verified' => true,
        ]);
    }
}
