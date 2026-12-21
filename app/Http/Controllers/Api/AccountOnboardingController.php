<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Auth\AccountOnboarding;
use App\Auth\CodeRefusal;
use App\Auth\PatientCodeDispatcher;
use App\Auth\PatientLogin;
use App\Auth\PatientLoginRefused;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * The first sign-in of an account somebody else created: the number, the code, the
 * password.
 *
 * The order is the server's, not the client's. A code is only issued for an account
 * that still owes this step, the password route refuses an account whose number has not
 * answered, and the token the code step returns opens that one route and nothing else.
 * A client that calls the steps out of order is sent back to the step it missed.
 */
final class AccountOnboardingController extends Controller
{
    public function __construct(
        private readonly PatientLogin $login,
        private readonly AccountOnboarding $onboarding,
    ) {}

    public function requestCode(Request $request): JsonResponse
    {
        $data = $request->validate(['phone' => ['required', 'string', 'max:20']]);

        $phone = $this->login->normalize((string) $data['phone']);

        if ($phone === null) {
            throw ValidationException::withMessages(['phone' => 'phone_invalid']);
        }

        // The same answer for a number that owes this step and one that does not: this
        // endpoint must not become a way to ask which numbers hold an account.
        /** @var array<string, mixed> $payload */
        $payload = [
            'phone' => $phone,
            'next' => AccountOnboarding::CODE,
            'expires_in' => $this->login->ttlSeconds(),
            'sent' => false,
            'delivery' => 'not_sent',
        ];

        $user = User::query()->where('phone', $phone)->first();

        // No account, a closed one, or one that owes this step nothing: nothing is sent
        // for any of them, and a door that answered 200 here would be telling the client
        // a code is on its way. The body still says what it knows; the status says the
        // message did not leave.
        if (
            $user === null
            || $user->account_status !== 'active'
            || $this->onboarding->nextStep($user) !== AccountOnboarding::PHONE
        ) {
            return $this->notSent($payload);
        }

        try {
            $issued = $this->login->issueOnboarding($user);
        } catch (PatientLoginRefused $refused) {
            return response()->json(
                [
                    'reason' => $refused->reason,
                    'message' => CodeRefusal::covers($refused->reason)
                        ? CodeRefusal::message($refused->reason)
                        : __('errors.code.code_limit_reached'),
                ],
                $refused->status,
                $refused->retryAfter === null ? [] : ['Retry-After' => (string) $refused->retryAfter],
            );
        }

        $delivery = $this->sendNow($issued['delivery_id']);

        $reason = $delivery['status'] === 'sent'
            ? null
            : CodeRefusal::fromProvider($delivery['reason'], null);

        $payload['delivery_id'] = $issued['delivery_id'];
        $payload['sent'] = $delivery['status'] === 'sent';
        $payload['delivery'] = $delivery['status'];
        $payload['reason'] = $reason;
        $payload['message'] = $reason === null ? null : CodeRefusal::message($reason);
        $payload['provider_code'] = $reason === null ? null : $delivery['reason'];
        $payload['failure_reason'] = $reason;

        $demoCode = $this->login->demoCodeFor($issued, $phone);

        if ($demoCode !== null) {
            $payload['demo_code'] = $demoCode;
        }

        // The provider refusing a second message inside its own cooldown is not a
        // failure: a code was accepted for this number moments ago. Every other answer
        // that did not put a message on its way is a 502.
        if ($payload['sent'] !== true) {
            return $this->notSent($payload);
        }

        return response()->json($payload);
    }

    /**
     * The number on a held account, typed by the person holding it.
     *
     * The clinic makes the account, so the number it carries may be nobody's yet or may
     * be missing altogether: the first sign-in asks for it, and it is kept only once a
     * code has answered. A number already proved is left alone - re-typing the same one
     * must not undo the proof - and a number another account holds is refused, because
     * the account it belongs to is somebody else's.
     */
    public function attachPhone(Request $request): JsonResponse
    {
        $user = $request->user();

        abort_unless($user instanceof User, 401);

        if (! (bool) $user->password_change_required) {
            return response()->json([
                'reason' => 'onboarding_complete',
                'message' => 'الحساب جاهز، مفيش خطوة ناقصة.',
            ], 409);
        }

        $data = $request->validate(['phone' => ['required', 'string', 'max:20']]);

        $phone = $this->login->normalize((string) $data['phone']);

        if ($phone === null) {
            throw ValidationException::withMessages(['phone' => 'phone_invalid']);
        }

        $taken = User::query()
            ->where('phone', $phone)
            ->where('id', '<>', (string) $user->id)
            ->exists();

        if ($taken) {
            throw ValidationException::withMessages(['phone' => 'phone_taken']);
        }

        if ((string) $user->phone !== $phone) {
            DB::table('users')->where('id', (string) $user->id)->update([
                'phone' => $phone,
                'phone_verified_at' => null,
                'updated_at' => now(),
            ]);
        }

        return response()->json([
            'phone' => $phone,
            'verified' => false,
            'next' => AccountOnboarding::PHONE,
        ]);
    }

    /**
     * The answer when no message left: the body says what happened, the status says it
     * did not happen.
     *
     * @param  array<string, mixed>  $payload
     */
    private function notSent(array $payload): JsonResponse
    {
        $payload['error'] = CodeRefusal::CODE_NOT_SENT;

        return response()->json($payload, 502);
    }

    public function verify(Request $request): JsonResponse
    {
        $data = $request->validate([
            'phone' => ['required', 'string', 'max:20'],
            'code' => ['required', 'string', 'max:8'],
        ]);

        $phone = $this->login->normalize((string) $data['phone']);

        if ($phone === null) {
            throw ValidationException::withMessages(['phone' => 'phone_invalid']);
        }

        $user = User::query()->where('phone', $phone)->first();

        // An account that owes nothing, or does not exist, is answered like a wrong
        // code: the number's state is not this endpoint's to report.
        if ($user === null || $this->onboarding->nextStep($user) === null) {
            throw ValidationException::withMessages(['code' => 'code_invalid']);
        }

        if (! $this->login->verifyOnboarding($user, (string) $data['code'])) {
            throw ValidationException::withMessages(['code' => 'code_invalid']);
        }

        // The number has answered. What is left is the password, and the token below
        // reaches that one route: everything else answers with the step still owed.
        return response()->json([
            'token' => $user->createToken('account-onboarding', ['onboarding'])->plainTextToken,
            'token_type' => 'Bearer',
            'next' => AccountOnboarding::PASSWORD,
            'user' => [
                'id' => (string) $user->id,
                'name' => (string) $user->name,
                'phone' => $phone,
                'phone_verified' => true,
            ],
        ]);
    }

    public function setPassword(Request $request): JsonResponse
    {
        $user = $request->user();

        abort_unless($user instanceof User, 401);

        if ($this->onboarding->nextStep($user) === null) {
            return response()->json([
                'reason' => 'onboarding_complete',
                'message' => 'الحساب جاهز، سجّل الدخول بكلمة المرور بتاعتك.',
            ], 409);
        }

        // The number comes first, and this is where it is enforced: a caller holding
        // only the code step is told which step it missed instead of being let through.
        if ($this->onboarding->owesPhone($user)) {
            return response()->json([
                'reason' => 'phone_unverified',
                'next' => AccountOnboarding::PHONE,
                'message' => 'أكد رقم الموبايل الأول.',
            ], 403);
        }

        $data = $request->validate([
            // The address the holder wants on the account. The one the clinic typed may
            // be a placeholder, and this is the one step that can replace it.
            'email' => ['sometimes', 'required', 'string', 'email:rfc', 'max:254', Rule::unique('users', 'email')->ignore((string) $user->id)],
            'password' => ['required', 'string', Password::min(12), 'confirmed'],
        ]);

        $email = isset($data['email']) ? mb_strtolower(trim((string) $data['email'])) : null;

        $this->onboarding->complete($user, (string) $data['password'], $email);

        $fresh = $user->refresh();

        return response()->json([
            'token' => $fresh->createToken('api')->plainTextToken,
            'token_type' => 'Bearer',
            'next' => null,
            'user' => [
                'id' => (string) $fresh->id,
                'name' => (string) $fresh->name,
                'email' => $fresh->email,
                'phone' => $fresh->phone,
                'password_change_required' => false,
                'phone_verified' => $fresh->phone_verified_at !== null,
            ],
        ]);
    }

    /**
     * @return array{status: string, reason: ?string, message_id: ?string}
     */
    private function sendNow(?string $id): array
    {
        if ($id === null || $id === '') {
            return ['status' => 'unknown', 'reason' => null, 'message_id' => null];
        }

        try {
            return app(PatientCodeDispatcher::class)->sendNow(PatientCodeDispatcher::SIGN_IN, $id);
        } catch (Throwable $exception) {
            // A delivery must never fail the request that asked for it.
            Log::warning('account onboarding code send failed in the request', [
                'error' => $exception->getMessage(),
            ]);

            return ['status' => 'failed', 'reason' => 'provider_unreachable', 'message_id' => null];
        }
    }
}
