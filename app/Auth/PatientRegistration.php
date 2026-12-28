<?php

declare(strict_types=1);

namespace App\Auth;

use App\Models\User;
use App\Support\CurrentClinic;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * A patient creates their own account, and the number proves itself first.
 *
 * Registration is two steps, in this order: the number asks for a code, the code is
 * delivered over WhatsApp, and only that code creates the account. Nothing is written
 * to users or patients before it comes back, so a mistyped number - or somebody
 * else's - never becomes an account, and users.phone_verified_at is a fact rather than
 * a promise. The booking and profile doors read that column.
 *
 * The intent row holds the name and the password hash for the few minutes the code
 * lives, and the code itself is stored the way PatientLogin stores its codes: as an
 * HMAC, never in the clear. The unique key on users.phone is still the real guard
 * against two accounts for one number, and the read before it only turns the race into
 * the same refusal as the ordinary case.
 */
final class PatientRegistration
{
    /** Wrong codes one intent accepts before it is spent. */
    private const MAX_ATTEMPTS = 5;

    public function __construct(
        private readonly PatientLogin $codes,
        private readonly PatientCodeDispatcher $dispatcher,
    ) {}

    /**
     * Ask for a code, and hold the account until the code comes back.
     *
     * @return array{phone: string, delivery_id: string, expires_at: string, sent: bool, delivery: string, failure_reason: ?string, demo_code: ?string}
     *
     * @throws PatientLoginRefused
     */
    public function start(string $name, string $phone, string $password, ?string $ip = null, ?string $birthdate = null, ?string $providerId = null): array
    {
        $normalized = $this->codes->normalize($phone);

        if ($normalized === null) {
            throw new PatientLoginRefused('phone_invalid', 422);
        }

        $name = trim($name);

        if ($name === '') {
            throw new PatientLoginRefused('name_required', 422);
        }

        if (DB::table('users')->where('phone', $normalized)->exists()) {
            throw new PatientLoginRefused('phone_taken', 422);
        }

        // Two budgets guard this door: one per number, so a single number cannot be
        // used to spray registrations, and one per address, so one client cannot sweep
        // a range of numbers.
        $this->guardRate('patient-register:number:'.$normalized, max(1, (int) config('throttles.patient_register_number_per_hour', 3)), 3600);
        $this->guardRate('patient-register:ip:'.($ip ?? 'unknown'), max(1, (int) config('throttles.patient_register_ip_per_hour', 5)), 3600);

        $code = $this->codes->generateCode();
        $expiresAt = now()->addMinutes($this->codes->ttlMinutes());

        DB::table('patient_registration_intents')
            ->where('phone', $normalized)
            ->whereNull('consumed_at')
            ->update(['consumed_at' => now()]);

        $intentId = (string) Str::uuid();

        // The row is written before the response goes out, so the code is stored even
        // if the delivery never happens; only the message waits.
        DB::table('patient_registration_intents')->insert([
            'id' => $intentId,
            'phone' => $normalized,
            'name' => $name,
            'birthdate' => $birthdate,
            // The centre this account belongs to. The product is one centre per
            // deployment, so a sign-up is that centre's whether or not the client named
            // it: the id the client sent is honoured when it is a real centre, and the
            // deployment's own centre is the answer when none was sent. It is held here
            // for the few minutes the code lives and written as a link only when the code
            // creates the account - a sign-up that is never confirmed links nothing.
            'provider_id' => $this->centreFor($providerId),
            'password_hash' => bcrypt($password),
            'code_hash' => $this->codes->hash($code),
            'attempts' => 0,
            'delivery_status' => 'pending',
            'expires_at' => $expiresAt,
            'consumed_at' => null,
            'created_at' => now(),
        ]);

        // The message is written to the row and then sent here, in this request: a
        // patient who just gave their number is watching for the code, and a message
        // left in the outbox is a message that arrives when something else happens to
        // run. The provider has a ten second ceiling, and the row records whatever it
        // answered.
        $this->dispatcher->queue(PatientCodeDispatcher::REGISTRATION, $intentId, $normalized, $code);

        $delivery = $this->dispatcher->sendNow(PatientCodeDispatcher::REGISTRATION, $intentId);

        // The demo deployment answers the seeded numbers with the code, exactly as the
        // sign-in door does; every other number is only ever told that a message was
        // attempted.
        $demo = in_array($normalized, $this->codes->demoPhones(), true) ? $code : null;

        return [
            'phone' => $normalized,
            'delivery_id' => $intentId,
            'expires_at' => $expiresAt->toIso8601String(),
            // What the provider actually answered, not what was hoped for: `sent`
            // only when it took the message, and the reason when it did not.
            'sent' => $delivery['status'] === 'sent',
            'delivery' => $delivery['status'] === 'sent' ? 'sent' : 'failed',
            // The reason, in the closed set the client can act on, with the provider's
            // own word kept beside it and a sentence a person can read.
            'reason' => $delivery['status'] === 'sent' ? null : CodeRefusal::fromProvider($delivery['reason'], null),
            'message' => $delivery['status'] === 'sent' ? null : CodeRefusal::message(CodeRefusal::fromProvider($delivery['reason'], null)),
            'provider_code' => $delivery['status'] === 'sent' ? null : $delivery['reason'],
            'failure_reason' => $delivery['status'] === 'sent' ? null : CodeRefusal::fromProvider($delivery['reason'], null),
            'demo_code' => $demo,
        ];
    }

    /**
     * The code creates the account it was asked for.
     *
     * @return array{user: User, patient: object}
     *
     * @throws PatientLoginRefused
     */
    public function verify(string $phone, string $code): array
    {
        $normalized = $this->codes->normalize($phone);

        if ($normalized === null) {
            throw new PatientLoginRefused('phone_invalid', 422);
        }

        $intent = DB::table('patient_registration_intents')
            ->where('phone', $normalized)
            ->whereNull('consumed_at')
            ->orderByDesc('created_at')
            ->first();

        if ($intent === null) {
            throw new PatientLoginRefused('registration_not_found', 422);
        }

        /** @var array<string, mixed> $row */
        $row = (array) $intent;

        if (now()->greaterThan($row['expires_at'])) {
            throw new PatientLoginRefused('code_expired', 422);
        }

        if ((int) $row['attempts'] >= self::MAX_ATTEMPTS) {
            throw new PatientLoginRefused('code_attempts_exhausted', 429);
        }

        if (! hash_equals((string) $row['code_hash'], $this->codes->hash($code))) {
            DB::table('patient_registration_intents')
                ->where('id', (string) $row['id'])
                ->increment('attempts');

            throw new PatientLoginRefused('code_invalid', 422);
        }

        if (DB::table('users')->where('phone', $normalized)->exists()) {
            throw new PatientLoginRefused('phone_taken', 422);
        }

        try {
            $user = DB::transaction(function () use ($row, $normalized): User {
                $now = now();

                $user = User::query()->create([
                    'name' => (string) $row['name'],
                    'phone' => $normalized,
                    // The hash the intent carried, not a re-hash of a plain password:
                    // the password never leaves the request that chose it.
                    'password' => (string) $row['password_hash'],
                    'account_status' => 'active',
                    'phone_verified_at' => $now,
                ]);

                $patientId = (string) Str::uuid();

                DB::table('patients')->insert([
                    'id' => $patientId,
                    'user_id' => (string) $user->id,
                    'display_name' => (string) $row['name'],
                    // The one column the product reads. The registration intent carries
                    // the date; the account stores it where the profile and the desk look.
                    'date_of_birth' => $row['birthdate'] === null ? null : (string) $row['birthdate'],
                    'phone' => $normalized,
                    'locale' => 'ar',
                    'status' => 'active',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                // The account is this centre's patient from the moment it exists. The
                // link is the relationship the directory reads, and writing it here -
                // rather than waiting for a booking to imply it - is what lets a manager
                // see somebody who has registered and not yet been seen.
                $provider = $row['provider_id'] ?? null;

                if (is_string($provider) && $provider !== '') {
                    $exists = DB::table('provider_patient_links')
                        ->where('provider_id', $provider)
                        ->where('patient_id', $patientId)
                        ->exists();

                    if (! $exists) {
                        DB::table('provider_patient_links')->insert([
                            'id' => (string) Str::uuid(),
                            'provider_id' => $provider,
                            'patient_id' => $patientId,
                            'linked_by' => null,
                            'reason' => 'registered',
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]);
                    }
                }

                DB::table('patient_registration_intents')
                    ->where('id', (string) $row['id'])
                    ->update(['consumed_at' => $now]);

                return $user;
            });
        } catch (QueryException $exception) {
            // Only a duplicate key means the number was taken while this code was in
            // flight. Anything else is a failure of this application, and it says so
            // instead of blaming the caller's number.
            if ($this->isDuplicateKey($exception)) {
                throw new PatientLoginRefused('phone_taken', 422);
            }

            throw $exception;
        }

        RateLimiter::clear('patient-register:number:'.$normalized);

        $patient = DB::table('patients')->where('user_id', (string) $user->id)->first();

        if ($patient === null) {
            throw new PatientLoginRefused('registration_failed', 500);
        }

        return ['user' => $user, 'patient' => $patient];
    }

    /**
     * The centre the client named, or none.
     *
     * A client cannot make its sign-up belong to a centre that does not exist, and a
     * malformed id is not a refusal of the registration: the account is still the
     * person's, it simply starts with no centre attached.
     */
    private function centreFor(?string $providerId): ?string
    {
        if (is_string($providerId) && Str::isUuid($providerId)
            && DB::table('providers')->where('id', $providerId)->exists()) {
            return $providerId;
        }

        // The centre this deployment serves, the same authority the console and the
        // booking route open on. One centre per deployment is the product's shape, so
        // this is not a guess between centres: it is the only one there is.
        $configured = CurrentClinic::providerId();

        if ($configured !== null) {
            return $configured;
        }

        // A deployment with no centre named and more than one in the table cannot say
        // which one this person signed up at, and inventing an answer would file a
        // patient under a clinic they have never spoken to. No link is the honest answer.
        $all = DB::table('providers')->pluck('id');

        return $all->count() === 1 ? (string) $all->first() : null;
    }

    private function guardRate(string $key, int $maxAttempts, int $decaySeconds): void
    {
        if (RateLimiter::tooManyAttempts($key, $maxAttempts)) {
            throw new PatientLoginRefused('registration_limit_reached', 429, RateLimiter::availableIn($key));
        }

        RateLimiter::hit($key, $decaySeconds);
    }

    /** MySQL's duplicate entry, SQLite's unique constraint. */
    private function isDuplicateKey(QueryException $exception): bool
    {
        $code = $exception->errorInfo[1] ?? null;

        if ($code === 1062 || $code === 1555 || $code === 2067) {
            return true;
        }

        return str_contains(strtolower($exception->getMessage()), 'unique constraint');
    }
}
