<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Auth\AccountOnboarding;
use App\Auth\LoginRefused;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\SessionGuard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Registration and sign-in for both clients.
 *
 * A successful sign-in always returns a bearer token and also establishes the
 * stateful session, so the browser SPA keeps its cookie while the Flutter app
 * keeps the token. Neither client needs a second endpoint.
 */
final class AuthController extends Controller
{
    public function __construct(private readonly AccountOnboarding $onboarding) {}

    /**
     * A patient's own account, and only a patient's.
     *
     * A patient signs themselves up from their phone; that door is never shut, whatever
     * the deployment holds. It makes a patient and nothing else: staff are made from the
     * setup screen or an invitation inside the panel, and a role asked for here is
     * refused rather than quietly ignored.
     */
    public function register(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email:rfc', 'max:254', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'regex:/^\+[1-9][0-9]{7,14}$/'],
            'password' => ['required', 'string', Password::min(12)],
            // A client may say who it is making; anybody but a patient is refused.
            'role' => ['sometimes', 'string', 'in:patient'],
        ]);

        $user = User::query()->create([
            'name' => $data['name'],
            'email' => Str::lower($data['email']),
            'phone' => $data['phone'] ?? null,
            'password' => Hash::make($data['password']),
            'account_status' => 'active',
        ]);

        return $this->signedIn($request, $user, 201);
    }

    /**
     * The first account of a fresh deployment, and only that one.
     *
     * A deployment with nobody in it has no way in, so this door makes its first
     * administrator and then shuts: once any account exists it answers `setup_complete`.
     * It is separate from `register` on purpose - closing registration would close the
     * patients' own door, which is never closed.
     */
    public function setupAdmin(Request $request): JsonResponse
    {
        $created = DB::transaction(function () use ($request): ?User {
            // The check and the write share one transaction, so two callers racing for
            // the first account cannot both find the table empty.
            if (User::query()->exists()) {
                return null;
            }

            $data = $request->validate([
                'name' => ['required', 'string', 'max:255'],
                'email' => ['required', 'string', 'email:rfc', 'max:254', 'unique:users,email'],
                'phone' => ['nullable', 'string', 'regex:/^\+[1-9][0-9]{7,14}$/'],
                'password' => ['required', 'string', Password::min(12)],
            ]);

            return User::query()->create([
                'name' => $data['name'],
                'email' => Str::lower($data['email']),
                'phone' => $data['phone'] ?? null,
                'password' => Hash::make($data['password']),
                'account_status' => 'active',
            ]);
        });

        if (! $created instanceof User) {
            return response()->json([
                'reason' => 'setup_complete',
                'message' => 'هذا النظام جاهز بالفعل. سجّل الدخول بحسابك.',
            ], 403);
        }

        return $this->signedIn($request, $created, 201);
    }

    public function login(Request $request): JsonResponse
    {
        $user = $this->attempt($request);

        return $this->signedIn($request, $user);
    }

    /**
     * Token-only sign-in, for clients that must not create a session.
     */
    public function token(Request $request): JsonResponse
    {
        $user = $this->attempt($request);
        $next = $this->onboarding->nextStep($user);

        return response()->json([
            'user' => $this->payload($user),
            'token' => $this->mint($user, $next),
            'token_type' => 'Bearer',
            'next' => $next,
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user();

        abort_unless($user instanceof User, 401);

        return response()->json(['user' => $this->payload($user) + ['preferences' => $this->preferences($user)]]);
    }

    /**
     * The account's own name, changed by the person themselves.
     *
     * Not a supervisor editing a membership: this is the signed-in account writing its
     * own row, so there is no provider in the path and no membership to check.
     */
    public function updateMe(Request $request): JsonResponse
    {
        $user = $request->user();

        abort_unless($user instanceof User, 401);

        $changes = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
        ]);

        if ($changes !== []) {
            $user->forceFill($changes)->save();
        }

        $fresh = $user->fresh() ?? $user;

        return response()->json([
            'user' => $this->payload($fresh) + ['preferences' => $this->preferences($fresh)],
        ]);
    }

    public function updatePreferences(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $changes = $request->validate([
            'locale' => ['sometimes', 'required', 'in:ar,en'],
            'theme' => ['sometimes', 'required', 'in:light,dark'],
            'accent' => ['sometimes', 'required', 'in:brand,teal,lime,peach,ink'],
        ]);

        $user->forceFill($changes)->save();

        return response()->json(['preferences' => $this->preferences($user)]);
    }

    /** @return array{locale: string, theme: string, accent: string} */
    private function preferences(User $user): array
    {
        return [
            'locale' => $user->locale === 'en' ? 'en' : 'ar',
            'theme' => $user->theme === 'dark' ? 'dark' : 'light',
            'accent' => in_array($user->accent, ['brand', 'teal', 'lime', 'peach', 'ink'], true) ? (string) $user->accent : 'brand',
        ];
    }

    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();

        abort_unless($user instanceof User, 401);

        // Revoke the presented bearer token. Sanctum's plain-text token is
        // "<id>|<hash>", so the id in the header identifies the row to delete even
        // when the guard hands back a transient token for a session request.
        $presented = $request->bearerToken();

        if ($presented !== null) {
            $tokenId = explode('|', $presented, 2)[0];

            if (ctype_digit($tokenId)) {
                DB::table('personal_access_tokens')->where('id', (int) $tokenId)->delete();
            }
        }

        $token = $user->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            DB::table('personal_access_tokens')->where('id', $token->getKey())->delete();
        }

        /** @var SessionGuard $guard */
        $guard = Auth::guard('web');
        $guard->logout();

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return response()->json(['status' => 'signed_out']);
    }

    /**
     * Replacing the password an administrator set.
     *
     * The current password is required even though the caller is already signed in:
     * the point of this route is that the person holding a temporary password proves
     * they know it and then replaces it with one only they know. Every other token on
     * the account ends with the password it was issued under; the caller keeps the one
     * it presented, so it is not signed out of the session it is using.
     */
    public function changePassword(Request $request): JsonResponse
    {
        $user = $request->user();

        abort_unless($user instanceof User, 401);

        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', Password::min(12), 'different:current_password'],
        ]);

        if ($user->password === null || Hash::check((string) $data['current_password'], (string) $user->password) === false) {
            throw ValidationException::withMessages(['current_password' => __('auth.password')]);
        }

        // The temporary password is half of the first sign-in, not all of it: an account
        // that has not proved its number is sent back to that step, even here.
        if ($this->onboarding->owesPhone($user)) {
            return response()->json([
                'reason' => 'phone_unverified',
                'next' => AccountOnboarding::PHONE,
                'message' => __('errors.confirm_phone'),
            ], 403);
        }

        $user->forceFill([
            'password' => Hash::make((string) $data['password']),
            'password_change_required' => false,
        ])->save();

        $presented = $request->bearerToken();
        $keepId = $presented === null ? 0 : (int) explode('|', $presented, 2)[0];

        $tokens = DB::table('personal_access_tokens')->where('tokenable_id', (string) $user->id);

        if ($keepId > 0) {
            $tokens->where('id', '<>', $keepId);
        }

        $tokens->delete();

        return response()->json(['status' => 'password_changed']);
    }

    private function attempt(Request $request): User
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'email:rfc'],
            'password' => ['required', 'string'],
        ]);

        $key = 'auth:'.Str::lower($data['email']).'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages([
                'email' => __('auth.throttle', ['seconds' => RateLimiter::availableIn($key)]),
            ])->status(429);
        }

        $user = User::query()->where('email', Str::lower($data['email']))->first();

        // An unknown address and a wrong password are different answers, and the person
        // typing is owed the difference. The refusal names neither a role nor a centre:
        // it says only which of the two it was.
        if ($user === null) {
            RateLimiter::hit($key, 60);

            throw new LoginRefused('account_not_found', __('auth.account_not_found'));
        }

        if (Hash::check($data['password'], (string) $user->password) === false) {
            RateLimiter::hit($key, 60);

            throw new LoginRefused('bad_password', __('auth.bad_password'));
        }

        if ($user->account_status !== 'active') {
            throw ValidationException::withMessages([
                'email' => __('auth.inactive'),
            ])->status(403);
        }

        RateLimiter::clear($key);

        return $user;
    }

    private function signedIn(Request $request, User $user, int $status = 200): JsonResponse
    {
        $user->forceFill(['last_authenticated_at' => now()])->save();

        // A browser SPA gets the stateful cookie; a token client has no session
        // to write and simply keeps the bearer token from this response.
        if ($request->hasSession()) {
            /** @var SessionGuard $guard */
            $guard = Auth::guard('web');
            $guard->login($user);
            $request->session()->regenerate();
        }

        $next = $this->onboarding->nextStep($user);

        return response()->json([
            'user' => $this->payload($user),
            'token' => $this->mint($user, $next),
            'token_type' => 'Bearer',
            'next' => $next,
        ], $status);
    }

    /**
     * The token this sign-in earns.
     *
     * An account still owing its first sign-in gets a token for that flow alone: the
     * password step is the only route it opens, and the response says which step is
     * left. Every other route answers with that same step until the account is
     * released, so a client cannot walk past it.
     */
    private function mint(User $user, ?string $next): string
    {
        if ($next === null) {
            return $user->createToken('api')->plainTextToken;
        }

        return $user->createToken('account-onboarding', ['onboarding'])->plainTextToken;
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            // Whether the number on the account has answered a code. The first sign-in
            // draws its steps from this: an unproved number is the step before the password.
            'phone_verified' => $user->phone_verified_at !== null,
            'account_status' => $user->account_status,
            // Where the account's own picture answers, or null when it has none.
            'photo_url' => $user->photo_url,
            'password_change_required' => (bool) $user->password_change_required,
            'last_authenticated_at' => $user->last_authenticated_at?->toIso8601String(),
            // An account-level grant, not a membership: the platform screens are the only
            // ones that open without a clinic behind them.
            'platform_admin' => Gate::forUser($user)->allows('platform_admin'),
        ];
    }
}
