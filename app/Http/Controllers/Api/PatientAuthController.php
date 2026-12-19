<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Auth\PatientCodeDispatcher;
use App\Auth\PatientLogin;
use App\Auth\PatientLoginRefused;
use App\Auth\PatientPasswordLogin;
use App\Auth\PatientRegistration;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * The patient door: register an account, then sign in with the password chosen at
 * registration or with a one-time code on the phone.
 *
 * The token this returns always carries the `patient` ability and nothing else - the
 * account's own patient routes, and nothing a clinic screen would accept. A password
 * proves the account; a code proves the number.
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

        // This deployment has no queue worker: the request that fills the outbox drains
        // it, and anything an earlier request left behind. Guarded, because a delivery
        // must never fail the request that asked for it.
        $this->drainDeliveries();

        // The same answer for every number: whether an account exists, and whether it
        // may use this door, are not questions this endpoint answers.
        $payload = [
            'phone' => $phone,
            'delivery_id' => $issued['delivery_id'] ?? null,
            'expires_in' => $this->login->ttlSeconds(),
            // How long until the client may offer "send it again": the cooldown, not the
            // code's lifetime. A screen that counts down the lifetime shows minutes for a
            // door that answers in a minute.
            'resend_after' => $this->resendAfter(),
            // True when the message was accepted for delivery, which happens after this
            // response. A number that may not use this door answers exactly the same, so
            // this is not an oracle either.
            'sent' => $issued['sent'],
        ];

        $demoCode = $this->login->demoCodeFor($issued, $phone);

        if ($demoCode !== null) {
            $payload['demo_code'] = $demoCode;
        }

        return response()->json($payload);
    }

    /**
     * Step one of registering: the number asks for a code.
     *
     * The password is confirmed here, on the server, because a client that forgets to
     * compare the two fields must not be able to create an account with a password the
     * patient did not mean to type. Nothing is created yet: the account exists only
     * when the code comes back.
     */
    public function register(Request $request, PatientRegistration $registration): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:255'],
            'phone' => ['required', 'string', 'max:20'],
            'password' => ['required', 'string', Password::min(12), 'confirmed'],
        ]);

        try {
            $started = $registration->start(
                (string) $data['name'],
                (string) $data['phone'],
                (string) $data['password'],
                $request->ip(),
            );
        } catch (PatientLoginRefused $refused) {
            return $this->refused($refused);
        }

        return response()->json($started + ['resend_after' => $this->resendAfter()], 202);
    }

    /** The gap the code door keeps between two messages to the same number. */
    private function resendAfter(): int
    {
        return max(1, (int) config('throttles.patient_resend_cooldown_seconds', 60));
    }

    /**
     * What became of the message the client was told to expect.
     *
     * The id is the one the door handed back with its answer, so this tells a client
     * about the message it asked for and tells a stranger nothing about a number.
     */
    public function deliveryStatus(Request $request, PatientCodeDispatcher $dispatcher): JsonResponse
    {
        $data = $request->validate(['delivery_id' => ['required', 'string', 'max:64']]);

        // A client polling this id is a request arriving after the one that asked for the
        // code: drain first, so the message it is waiting for is on its way.
        $this->drainDeliveries();

        // The provider announces a failure a while after it accepts a message, so the
        // row is corrected before it is read: a client polling this id must not be told
        // "sent" about a message that has already failed.
        $dispatcher->recheckOne((string) $data['delivery_id']);

        $status = $dispatcher->status((string) $data['delivery_id']);

        if ($status === null) {
            return response()->json(['delivery' => 'unknown'], 404);
        }

        return response()->json(['delivery' => $status]);
    }

    /**
     * Step two: the code creates the account, and the session is handed over.
     */
    public function registerVerify(Request $request, PatientRegistration $registration): JsonResponse
    {
        $data = $request->validate([
            'phone' => ['required', 'string', 'max:20'],
            'code' => ['required', 'string', 'max:8'],
        ]);

        try {
            $registered = $registration->verify((string) $data['phone'], (string) $data['code']);
        } catch (PatientLoginRefused $refused) {
            return $this->refused($refused);
        }

        return $this->session($registered['user'], $registered['patient'], 201);
    }

    /**
     * Signing in with the number and the password chosen at registration.
     *
     * The answer is the same shape as the code door's, so a client switches doors
     * without learning a second response format.
     */
    public function passwordLogin(Request $request, PatientPasswordLogin $passwords): JsonResponse
    {
        $data = $request->validate([
            'phone' => ['required', 'string', 'max:20'],
            'password' => ['required', 'string'],
        ]);

        try {
            $user = $passwords->authenticate(
                (string) $data['phone'],
                (string) $data['password'],
                $request->ip(),
            );
        } catch (PatientLoginRefused $refused) {
            return $this->refused($refused);
        }

        return $this->session($user, $this->login->patientFor($user));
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

        return $this->session($user, $this->login->patientFor($user));
    }

    /**
     * The one shape a signed-in patient is handed: a token with the `patient`
     * ability, the account, and the patient record the app reads.
     *
     * Nothing secret is echoed: no password, no hash, no code, and no role the
     * account does not hold.
     */
    private function session(User $user, ?object $patient, int $status = 200): JsonResponse
    {
        return response()->json([
            'token' => $user->createToken('patient-portal', ['patient'])->plainTextToken,
            'user' => [
                'id' => (string) $user->id,
                'name' => (string) $user->name,
                'phone' => (string) $user->phone,
                'password_change_required' => (bool) $user->password_change_required,
            ],
            'patient' => $patient === null ? null : [
                'id' => (string) $patient->id,
                'display_name' => (string) $patient->display_name,
                // The account picture, so a signed-in app draws the face it already has
                // instead of asking the profile for it again.
                'photo_url' => $this->photoUrl(((array) $patient)['photo_url'] ?? null),
            ],
        ], $status);
    }

    /**
     * A sentence for the client, next to the machine-readable reason. The sentence
     * says nothing about which part of a sign-in was wrong, and nothing about whether
     * the number has an account.
     */
    /** The stored path as a URL the app can load, or null when there is no picture. */
    private function photoUrl(mixed $path): ?string
    {
        if (! is_string($path) || $path === '') {
            return null;
        }

        return str_starts_with($path, 'http') ? $path : asset('storage/'.ltrim($path, '/'));
    }

    private function messageFor(string $reason): string
    {
        return match ($reason) {
            'phone_invalid' => 'That mobile number is not valid.',
            'phone_taken' => 'That mobile number already has an account. Sign in instead.',
            'credentials_invalid' => 'The mobile number or the password is incorrect.',
            'account_inactive' => 'This account is not active.',
            'staff_account' => 'This account signs in on the clinic website.',
            'too_many_attempts' => 'Too many attempts. Try again later.',
            'registration_failed' => 'The account could not be created.',
            default => 'The request was refused.',
        };
    }

    /**
     * Send what the outbox is holding, without ever failing the request that drains it.
     *
     * The flush claims each row before it sends, so two requests draining at the same
     * moment never send one code twice, and the batch is small: a request that finds a
     * backlog pays seconds, not minutes.
     */
    /**
     * Start the outbox drain without making this request wait for the provider.
     *
     * Nothing outlives the request on this deployment, so the drain is a second request
     * to our own flush door: it carries the shared token, is fired and forgotten, and the
     * patient gets an answer while the message goes out. With no token configured there
     * is no door to call, so the drain stays inside this request.
     */
    private function drainDeliveries(): void
    {
        $token = (string) config('deliveries.flush_token', '');

        if ($token === '') {
            $this->drainNow();

            return;
        }

        try {
            Http::withHeaders(['X-Delivery-Token' => $token])
                ->connectTimeout(2)
                ->timeout(2)
                ->post(url('/api/v1/internal/deliveries/flush'));
        } catch (Throwable $exception) {
            // The message is already written to the outbox, so a kick that dies costs
            // seconds, not the code: the patient's next status poll drains the row too.
            Log::warning('patient code flush kick failed', ['error' => $exception->getMessage()]);
        }
    }

    /** Send what the outbox is holding, inside the request that is running now. */
    private function drainNow(): void
    {
        try {
            app(PatientCodeDispatcher::class)->flush(0, 1);
        } catch (Throwable $exception) {
            Log::warning('patient code flush failed', ['error' => $exception->getMessage()]);
        }
    }

    private function refused(PatientLoginRefused $refused): JsonResponse
    {
        $body = [
            'reason' => $refused->reason,
            'message' => $this->messageFor($refused->reason),
        ];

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
