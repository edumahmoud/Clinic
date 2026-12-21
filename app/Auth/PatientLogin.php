<?php

declare(strict_types=1);

namespace App\Auth;

use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Signing a patient in with their phone and a one-time code.
 *
 * The code is a credential, and this class treats it like one:
 *
 * - it is stored as an HMAC keyed by the application key, never in the clear, so a
 *   copy of the table is not a set of codes;
 * - it is six digits, single-use, and dies after a few minutes;
 * - it is never returned to a client and never written to a log. A demo deployment
 *   with no SMS provider can show it for the numbers seeded for the demo, and only
 *   those (see config/patient_login.php);
 * - a code is only ever issued for a number that may use this door at all: an
 *   account holding a clinic role or a platform grant signs in with its password,
 *   and this path refuses it rather than handing out a weaker second credential.
 *
 * Attempts are counted twice: against the code row, and against the phone for an
 * hour. The second count is the one that matters - a fresh code must not reset the
 * budget an attacker has already spent.
 */
final class PatientLogin
{
    public const SIGN_IN = 'sign_in';

    public const PHONE_CHANGE = 'phone_change';

    /** The code that proves the number on an account somebody else created. */
    public const ONBOARDING = 'account_onboarding';

    /** The answer for a number no account holds: registering is the door for that. */
    public const PHONE_NOT_REGISTERED = 'phone_not_registered';

    /** A local or international Egyptian number, normalised to E.164. */
    public function normalize(string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';

        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        }

        if (str_starts_with($digits, '20')) {
            $digits = '+'.$digits;
        } elseif (str_starts_with($digits, '0')) {
            $digits = '+20'.substr($digits, 1);
        } elseif (! str_starts_with($digits, '+')) {
            return null;
        }

        return preg_match('/^\+[1-9][0-9]{7,14}$/', $digits) === 1 ? $digits : null;
    }

    public function ttlSeconds(): int
    {
        return $this->ttlMinutes() * 60;
    }

    /**
     * Issue a code for this phone, retiring any code still open for it.
     *
     * `deliverable` is false when the number belongs to an account that may not use
     * this door: no code is stored and nothing is sent, and the caller must answer as
     * if one had been, so the endpoint is not a way to ask who works at a clinic.
     *
     * @return array{code: string, delivery_id: ?string, expires_at: string, request_id: string, deliverable: bool, sent: bool}
     *
     * @throws PatientLoginRefused when no account holds the number, or when it is asking too often
     */
    public function issue(string $phone): array
    {
        // Who may use this door is answered before how often it may be asked: a number
        // no account holds is refused for that reason, not told it asked a moment ago
        // when it asked nothing at all. Nothing is counted for it either, so a stranger
        // cannot spend the budget of a number that does have an account.
        if (! $this->isRegistered($phone)) {
            throw new PatientLoginRefused(self::PHONE_NOT_REGISTERED, 422);
        }

        $this->guardRequestRate(self::SIGN_IN.':'.$phone);

        $deliverable = $this->mayUsePatientDoor($phone);
        $code = $this->generateCode();
        $expiresAt = now()->addMinutes($this->ttlMinutes());
        $requestId = (string) Str::uuid();

        $codeId = null;

        if ($deliverable) {
            $codeId = $this->store($phone, $code, self::SIGN_IN, null, $expiresAt);
        }

        // The message is written to the row and sent by the flush: the provider takes
        // seconds and the patient is holding a phone.
        if ($codeId !== null) {
            app(PatientCodeDispatcher::class)->queue(PatientCodeDispatcher::SIGN_IN, $codeId, $phone, $code);
        }

        $sent = $codeId !== null;

        // The phone and the request id are enough to trace a delivery. The code is
        // not, and never goes to a log.
        Log::info('patient login code issued', [
            'request_id' => $requestId,
            'phone' => $phone,
            'deliverable' => $deliverable,
        ]);

        return [
            'code' => $code,
            'delivery_id' => $codeId,
            'expires_at' => $expiresAt->toDateTimeString(),
            'request_id' => $requestId,
            'deliverable' => $deliverable,
            'sent' => $sent,
        ];
    }

    /**
     * The code to show in a demo deployment, or null.
     *
     * The demo flag alone is not enough: the number has to be one of the seeded demo
     * numbers, and the request has to have been deliverable at all. Anything else is
     * a code that stays between this process and the log line that does not have it.
     *
     * @param  array{code: string, deliverable: bool}  $issued
     */
    public function demoCodeFor(array $issued, string $phone): ?string
    {
        if (! $this->demoEnabled()) {
            return null;
        }

        if ($issued['deliverable'] !== true) {
            return null;
        }

        return in_array($phone, $this->demoPhones(), true) ? (string) $issued['code'] : null;
    }

    /** The user this code signs in, or null when the code is wrong, spent or expired. */
    public function verify(string $phone, string $code): ?User
    {
        $this->guardVerifyRate(self::SIGN_IN.':'.$phone);

        // The same rule as issuing: this door signs an account in, it never opens one.
        // A code stored before the rule existed is not a reason to invent the account.
        if (! $this->isRegistered($phone)) {
            throw new PatientLoginRefused(self::PHONE_NOT_REGISTERED, 422);
        }

        $row = $this->openCode($phone, self::SIGN_IN, null);

        if ($row === null) {
            RateLimiter::hit($this->verifyKey(self::SIGN_IN.':'.$phone), 3600);

            return null;
        }

        if ($this->spentOrExpired($row)) {
            // A code that died of old age says so. On WhatsApp the message can land
            // after the window, and telling the patient the code was wrong sends them
            // hunting for a mistake they did not make.
            /** @var array<string, mixed> $data */
            $data = (array) $row;

            if (now()->greaterThan($data['expires_at'])) {
                throw new PatientLoginRefused('code_expired', 422);
            }

            return null;
        }

        if (! $this->matches($row, $code)) {
            $this->countFailure($row, self::SIGN_IN.':'.$phone);

            return null;
        }

        $this->consume($row);
        RateLimiter::clear($this->verifyKey(self::SIGN_IN.':'.$phone));

        // A number that may not use this door is refused even if a code reached it.
        if (! $this->mayUsePatientDoor($phone)) {
            return null;
        }

        return $this->userFor($phone);
    }

    /**
     * Issue the code that proves the number on an account somebody else created.
     *
     * This is not the patient door: the account already exists and holds a password
     * another person typed, so the code proves the number on it rather than signing
     * anyone in. It is stored under its own purpose, which keeps it apart from a
     * sign-in code for the same number.
     *
     * @return array{code: string, delivery_id: ?string, expires_at: string, request_id: string, deliverable: bool, sent: bool}
     *
     * @throws PatientLoginRefused when the number is asking too often
     */
    public function issueOnboarding(User $user): array
    {
        $phone = (string) $user->phone;

        $this->guardRequestRate(self::ONBOARDING.':'.$phone);

        $code = $this->generateCode();
        $expiresAt = now()->addMinutes($this->ttlMinutes());
        $requestId = (string) Str::uuid();

        $codeId = $this->store($phone, $code, self::ONBOARDING, (string) $user->id, $expiresAt);

        app(PatientCodeDispatcher::class)->queue(PatientCodeDispatcher::SIGN_IN, $codeId, $phone, $code);

        Log::info('account onboarding code issued', [
            'request_id' => $requestId,
            'user_id' => (string) $user->id,
        ]);

        return [
            'code' => $code,
            'delivery_id' => $codeId,
            'expires_at' => $expiresAt->toDateTimeString(),
            'request_id' => $requestId,
            'deliverable' => true,
            'sent' => true,
        ];
    }

    /**
     * Prove the number on the account, and record that it answered.
     *
     * `users.phone_verified_at` is the fact the rest of the system reads, so it is
     * written here, once, and only after the code comes back.
     */
    public function verifyOnboarding(User $user, string $code): bool
    {
        $phone = (string) $user->phone;

        $this->guardVerifyRate(self::ONBOARDING.':'.$phone);

        $row = $this->openCode($phone, self::ONBOARDING, (string) $user->id);

        if ($row === null) {
            RateLimiter::hit($this->verifyKey(self::ONBOARDING.':'.$phone), 3600);

            return false;
        }

        if ($this->spentOrExpired($row)) {
            return false;
        }

        if (! $this->matches($row, $code)) {
            $this->countFailure($row, self::ONBOARDING.':'.$phone);

            return false;
        }

        $this->consume($row);
        RateLimiter::clear($this->verifyKey(self::ONBOARDING.':'.$phone));

        DB::table('users')->where('id', (string) $user->id)->update([
            'phone_verified_at' => now(),
            'updated_at' => now(),
        ]);

        return true;
    }

    /**
     * Ask the new number to prove itself before it becomes the sign-in handle.
     *
     * @return array{code: string, expires_at: string, request_id: string, deliverable: bool, sent: bool}
     *
     * @throws PatientLoginRefused when the number is asking too often
     */
    public function issuePhoneChange(User $user, string $newPhone): array
    {
        $this->guardRequestRate(self::PHONE_CHANGE.':'.$newPhone);

        $code = $this->generateCode();
        $expiresAt = now()->addMinutes($this->ttlMinutes());
        $requestId = (string) Str::uuid();

        $codeId = $this->store($newPhone, $code, self::PHONE_CHANGE, (string) $user->id, $expiresAt);

        app(PatientCodeDispatcher::class)->queue(PatientCodeDispatcher::SIGN_IN, $codeId, $newPhone, $code);

        // Sent inside this request, like every other door that hands out a code.
        $sent = app(PatientCodeDispatcher::class)
            ->sendNow(PatientCodeDispatcher::SIGN_IN, $codeId)['status'] === 'sent';

        Log::info('patient phone change code issued', [
            'request_id' => $requestId,
            'user_id' => (string) $user->id,
            'phone' => $newPhone,
        ]);

        return [
            'code' => $code,
            'expires_at' => $expiresAt->toDateTimeString(),
            'request_id' => $requestId,
            'deliverable' => true,
            'sent' => $sent,
        ];
    }

    /**
     * Prove the new number and move the login onto it.
     *
     * Nothing about the account changes until the code comes back: the old number
     * keeps working, and a typo cannot hand the account to whoever owns the number
     * that was typed.
     */
    public function confirmPhoneChange(User $user, string $newPhone, string $code): bool
    {
        $this->guardVerifyRate(self::PHONE_CHANGE.':'.$newPhone);

        $row = $this->openCode($newPhone, self::PHONE_CHANGE, (string) $user->id);

        if ($row === null) {
            RateLimiter::hit($this->verifyKey(self::PHONE_CHANGE.':'.$newPhone), 3600);

            return false;
        }

        if ($this->spentOrExpired($row)) {
            return false;
        }

        if (! $this->matches($row, $code)) {
            $this->countFailure($row, self::PHONE_CHANGE.':'.$newPhone);

            return false;
        }

        $this->consume($row);
        RateLimiter::clear($this->verifyKey(self::PHONE_CHANGE.':'.$newPhone));

        // The number may have been taken while the code was in flight.
        $taken = User::query()
            ->where('phone', $newPhone)
            ->where('id', '!=', (string) $user->id)
            ->exists();

        if ($taken) {
            return false;
        }

        DB::transaction(function () use ($user, $newPhone): void {
            $now = now();

            DB::table('users')->where('id', (string) $user->id)->update([
                'phone' => $newPhone,
                'phone_verified_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('patients')->where('user_id', (string) $user->id)->update([
                'phone' => $newPhone,
                'updated_at' => $now,
            ]);
        });

        return true;
    }

    /** The patient record behind this user, created on first sign-in. */
    public function patientFor(User $user): ?object
    {
        $patient = DB::table('patients')->where('user_id', (string) $user->id)->first();

        if ($patient !== null) {
            return $patient;
        }

        // A staff account is not a patient because it signed in once.
        if (! $this->mayUsePatientDoorForUser((string) $user->id)) {
            return null;
        }

        if ($user->phone === null) {
            return null;
        }

        $id = (string) Str::uuid();

        DB::table('patients')->insert([
            'id' => $id,
            'user_id' => (string) $user->id,
            'display_name' => $user->name,
            'phone' => (string) $user->phone,
            'locale' => 'ar',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return DB::table('patients')->where('id', $id)->first();
    }

    /**
     * Whether this number may use the patient door at all.
     *
     * A number nobody holds is a new patient. A number that belongs to an account with
     * a clinic role or a platform grant is not: that account signs in with its
     * password, and this path would be a weaker second credential for it.
     */
    public function mayUsePatientDoor(string $phone): bool
    {
        $user = DB::table('users')->where('phone', $phone)->first(['id', 'account_status']);

        if ($user === null) {
            return true;
        }

        // A suspended or closed account is not sent a code: issuing one would spend a
        // message on an account this door will refuse anyway, and would tell whoever
        // holds the number that the account is still here.
        if ((string) $user->account_status !== 'active') {
            return false;
        }

        return $this->mayUsePatientDoorForUser((string) $user->id);
    }

    public function mayUsePatientDoorForUser(string $userId): bool
    {
        $holdsClinicRole = DB::table('provider_memberships')
            ->where('user_id', $userId)
            ->where('status', 'active')
            ->exists();

        if ($holdsClinicRole) {
            return false;
        }

        return DB::table('platform_role_assignments')
            ->where('user_id', $userId)
            ->where('status', 'active')
            ->whereNull('revoked_at')
            ->exists() === false;
    }

    /**
     * The account this number belongs to, or null when none does.
     *
     * There is no branch here that creates one: an account comes from registering, and
     * a sign-in that finds nothing to sign into is a refusal, not a sign-up.
     */
    private function userFor(string $phone): ?User
    {
        $existing = User::query()->where('phone', $phone)->first();

        if ($existing === null) {
            return null;
        }

        // A suspended or closed account stays closed. This door does not reopen it.
        if ($existing->account_status !== 'active') {
            return null;
        }

        if ($existing->phone_verified_at === null) {
            $existing->forceFill(['phone_verified_at' => now()])->save();
        }

        return $existing;
    }

    /** Whether an account already holds this number. */
    public function isRegistered(string $phone): bool
    {
        return DB::table('users')->where('phone', $phone)->exists();
    }

    /**
     * @return object|null the open code row for this phone and purpose
     */
    private function openCode(string $phone, string $purpose, ?string $userId): ?object
    {
        return DB::table('patient_login_codes')
            ->where('phone', $phone)
            ->where('purpose', $purpose)
            ->when(
                $userId !== null,
                static fn ($query) => $query->where('user_id', $userId),
            )
            ->whereNull('consumed_at')
            ->orderByDesc('created_at')
            ->first();
    }

    private function spentOrExpired(object $row): bool
    {
        /** @var array<string, mixed> $data */
        $data = (array) $row;

        if (now()->greaterThan($data['expires_at'])) {
            return true;
        }

        return (int) $data['attempts'] >= $this->maxAttemptsPerCode();
    }

    private function matches(object $row, string $code): bool
    {
        /** @var array<string, mixed> $data */
        $data = (array) $row;

        return hash_equals((string) $data['code_hash'], $this->hash($code));
    }

    private function countFailure(object $row, string $rateKey): void
    {
        /** @var array<string, mixed> $data */
        $data = (array) $row;

        DB::table('patient_login_codes')->where('id', (string) $data['id'])->increment('attempts');
        RateLimiter::hit($this->verifyKey($rateKey), 3600);
    }

    private function consume(object $row): void
    {
        /** @var array<string, mixed> $data */
        $data = (array) $row;

        DB::table('patient_login_codes')->where('id', (string) $data['id'])->update(['consumed_at' => now()]);
    }

    /**
     * Store the code and return its row id, so the delivery can be recorded on it.
     */
    private function store(string $phone, string $code, string $purpose, ?string $userId, CarbonInterface $expiresAt): string
    {
        $id = (string) Str::uuid();

        DB::transaction(function () use ($id, $phone, $code, $purpose, $userId, $expiresAt): void {
            DB::table('patient_login_codes')
                ->where('phone', $phone)
                ->where('purpose', $purpose)
                ->whereNull('consumed_at')
                ->update(['consumed_at' => now()]);

            DB::table('patient_login_codes')->insert([
                'id' => $id,
                'phone' => $phone,
                'user_id' => $userId,
                'purpose' => $purpose,
                'code_hash' => $this->hash($code),
                'attempts' => 0,
                'delivery_status' => 'pending',
                'expires_at' => $expiresAt,
                'consumed_at' => null,
                'created_at' => now(),
            ]);
        });

        return $id;
    }

    /**
     * The stored form of a code: an HMAC keyed by the application key, so a copy of
     * the table cannot be turned back into codes by trying the ten thousand values a
     * short numeric code has.
     */
    public function hash(string $code): string
    {
        return hash_hmac('sha256', $code, (string) config('app.key'));
    }

    public function generateCode(): string
    {
        $digits = max(4, min(8, (int) config('patient_login.code_digits', 6)));

        return str_pad((string) random_int(0, (10 ** $digits) - 1), $digits, '0', STR_PAD_LEFT);
    }

    /**
     * @throws PatientLoginRefused
     */
    private function guardRequestRate(string $scope): void
    {
        $cooldownKey = 'patient-login:resend:'.$scope;
        $cooldown = max(1, (int) config('throttles.patient_resend_cooldown_seconds', 60));

        if (RateLimiter::tooManyAttempts($cooldownKey, 1)) {
            throw new PatientLoginRefused('code_recently_sent', 429, RateLimiter::availableIn($cooldownKey));
        }

        $hourlyKey = 'patient-login:hourly:'.$scope;
        $perHour = max(1, (int) config('throttles.patient_codes_per_hour', 5));

        if (RateLimiter::tooManyAttempts($hourlyKey, $perHour)) {
            throw new PatientLoginRefused('code_limit_reached', 429, RateLimiter::availableIn($hourlyKey));
        }

        RateLimiter::hit($cooldownKey, $cooldown);
        RateLimiter::hit($hourlyKey, 3600);
    }

    /**
     * @throws PatientLoginRefused
     */
    private function guardVerifyRate(string $scope): void
    {
        $key = $this->verifyKey($scope);

        if (RateLimiter::tooManyAttempts($key, $this->maxAttemptsPerPhone())) {
            throw new PatientLoginRefused('code_attempts_exhausted', 429, RateLimiter::availableIn($key));
        }
    }

    private function verifyKey(string $scope): string
    {
        return 'patient-login:verify:'.$scope;
    }

    private function demoEnabled(): bool
    {
        return (bool) config('patient_login.demo', false);
    }

    /**
     * @return array<int, string>
     */
    public function demoPhones(): array
    {
        $raw = (string) config('patient_login.demo_phones', '');

        $phones = [];

        foreach (explode(',', $raw) as $candidate) {
            $normalized = $this->normalize(trim($candidate));

            if ($normalized !== null) {
                $phones[] = $normalized;
            }
        }

        return array_values(array_unique($phones));
    }

    public function ttlMinutes(): int
    {
        return max(1, (int) config('patient_login.ttl_minutes', 5));
    }

    private function maxAttemptsPerCode(): int
    {
        return max(1, (int) config('patient_login.max_attempts_per_code', 5));
    }

    private function maxAttemptsPerPhone(): int
    {
        return max(1, (int) config('patient_login.max_attempts_per_phone', 10));
    }
}
