<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Auth\CodeRefusal;
use App\Auth\PatientCodeDispatcher;
use App\Auth\PatientLogin;
use App\Auth\PatientLoginRefused;
use App\Auth\PatientPasswordLogin;
use App\Auth\PatientRegistration;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\PatientPhoto;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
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

        // The code is sent by the request that asked for it. The patient is looking at
        // the phone in their hand: a message waiting on a cron is a message that shows
        // up a minute late, and the answer below says what the provider actually did
        // with it.
        $delivery = $this->sendNow(PatientCodeDispatcher::SIGN_IN, $issued['delivery_id'] ?? null);

        // A message that was not taken is a refusal, and a refusal has a reason: the
        // provider's mapped into our closed set, or ours when we are the ones refusing.
        $reason = $delivery['status'] === 'sent'
            ? null
            : CodeRefusal::fromProvider($delivery['reason'], null);

        // Anything an earlier request left behind is drained as well, so a message that
        // lost its request is not stuck until the cron finds it.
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
            // True only when the provider took the message, which this request found
            // out for itself. A number that may not use this door answers exactly the
            // same, so this is not an oracle either.
            'sent' => $delivery['status'] === 'sent',
            'delivery' => $delivery['status'],
            // Why, in a code the client can act on and a sentence a person can read.
            // Null only when the provider took the message.
            'reason' => $reason,
            'message' => $reason === null ? null : CodeRefusal::message($reason),
            // The provider's own word, unmapped: kept for support, never shown.
            'provider_code' => $reason === null ? null : $delivery['reason'],
            'failure_reason' => $reason,
        ];

        $demoCode = $this->login->demoCodeFor($issued, $phone);

        if ($demoCode !== null) {
            $payload['demo_code'] = $demoCode;
        }

        // A code that did not leave is not a success. The body still carries what
        // happened and why - the reason, the provider's own word, the sentence a person
        // reads - but the status says the message did not go, so a client that reads
        // only the status cannot tell the patient to wait for a code nobody sent.
        //
        // One answer keeps 200: the provider refusing a second message to a number
        // inside its own cooldown. A code was accepted for that number moments ago and
        // it is the one the patient is waiting for, so the door already answered `sent`
        // for it and never reaches this branch.
        if ($delivery['status'] !== 'sent') {
            $payload['error'] = CodeRefusal::CODE_NOT_SENT;

            return response()->json($payload, 502);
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
            'password' => ['required', 'string', Password::min(8), 'confirmed'],
            // The centre the person signed up at, when the flow that started the sign-up
            // knows one. Optional: the account is the person's either way, and a client
            // that names nothing simply attaches no centre.
            'provider_id' => ['nullable', 'uuid'],
            // The date is required at sign-up, and the window is the one a clinic can
            // act on: today or earlier, and not more than a hundred and twenty years back.
            'birthdate' => [
                'required',
                'date_format:Y-m-d',
                'before_or_equal:today',
                'after_or_equal:'.now()->subYears(120)->format('Y-m-d'),
            ],
        ]);

        try {
            $started = $registration->start(
                (string) $data['name'],
                (string) $data['phone'],
                (string) $data['password'],
                $request->ip(),
                (string) $data['birthdate'],
                is_string($data['provider_id'] ?? null) ? (string) $data['provider_id'] : null,
            );
        } catch (PatientLoginRefused $refused) {
            return $this->refused($refused);
        }

        $body = $started + ['resend_after' => $this->resendAfter()];

        // Accepted only when the message was. A registration the provider refused is
        // not an account waiting on a code: it is a request the patient has to send
        // again, and a 202 would leave them watching a phone that will not ring.
        if ($started['sent'] !== true) {
            $body['error'] = CodeRefusal::CODE_NOT_SENT;

            return response()->json($body, 502);
        }

        return response()->json($body, 202);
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
            return response()->json([
                'delivery' => 'unknown',
                'reason' => CodeRefusal::DELIVERY_UNKNOWN,
                'message' => CodeRefusal::message(CodeRefusal::DELIVERY_UNKNOWN),
            ], 404);
        }

        // A failure the client is polling for carries the same reason its first answer
        // would have carried: a code that failed a minute later is still a code that
        // failed for a reason, and the client must not be left to invent one.
        if ($status !== 'sent') {
            $reason = CodeRefusal::fromProvider($dispatcher->reasonFor((string) $data['delivery_id']), null);

            return response()->json([
                'delivery' => $status,
                'reason' => $reason,
                'message' => CodeRefusal::message($reason),
            ]);
        }

        return response()->json(['delivery' => $status, 'reason' => null, 'message' => null]);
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
                'birthdate' => $this->birthdate(((array) $patient)['date_of_birth'] ?? null),
                'age' => $this->age(((array) $patient)['date_of_birth'] ?? null),
                // The account picture, so a signed-in app draws the face it already has
                // instead of asking the profile for it again.
                // Drawn now, from the row that holds the bytes, so a link is never
                // older than the answer that carries it.
                'photo_url' => PatientPhoto::urlFor((string) (((array) $patient)['id'] ?? '')),
            ],
        ], $status);
    }

    /** The stored date, as the one shape the app parses. */
    private function birthdate(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? substr($value, 0, 10) : null;
    }

    /**
     * Age in whole years, counted from the date itself so the birthday is the day it
     * changes and not the first of January.
     */
    private function age(mixed $value): ?int
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        return (int) Carbon::parse($value)->age;
    }

    /**
     * The sentence a client shows for a refusal.
     *
     * Every reason in the sign-in path has one, because a screen that only knows the
     * request failed invents the rest: the patient is told what to do next instead.
     */
    private function messageFor(string $reason): string
    {
        return match ($reason) {
            'phone_invalid' => __('errors.patient.phone_invalid'),
            // No account holds this number, and this door does not open one: the
            // patient is sent to registering rather than left to guess.
            'phone_not_registered' => __('errors.patient.phone_not_registered'),
            'phone_taken' => __('errors.patient.phone_taken'),
            'credentials_invalid' => __('errors.patient.credentials_invalid'),
            'account_inactive' => __('errors.patient.account_inactive'),
            'staff_account' => __('errors.patient.staff_account'),
            'too_many_attempts' => __('errors.patient.too_many_attempts'),
            'registration_failed' => __('errors.patient.registration_failed'),
            default => __('errors.patient.other'),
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
     * @return array{status: string, reason: string|null, message_id: string|null}
     */
    private function sendNow(string $table, ?string $id): array
    {
        if ($id === null || $id === '') {
            return ['status' => 'unknown', 'reason' => null, 'message_id' => null];
        }

        try {
            return app(PatientCodeDispatcher::class)->sendNow($table, $id);
        } catch (Throwable $exception) {
            // A delivery must never fail the request that asked for it.
            Log::warning('patient code send failed in the request', ['error' => $exception->getMessage()]);

            return ['status' => 'failed', 'reason' => 'provider_unreachable', 'message_id' => null];
        }
    }

    private function drainDeliveries(): void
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
            'message' => CodeRefusal::covers($refused->reason)
                ? CodeRefusal::message($refused->reason)
                : $this->messageFor($refused->reason),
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
