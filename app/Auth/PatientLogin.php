<?php

declare(strict_types=1);

namespace App\Auth;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Signing a patient in with their phone and a one-time code.
 *
 * The code is stored hashed, is single-use, and expires after five minutes. There is
 * no SMS provider connected yet: outside production the code is written to the log and
 * returned to the caller so the flow can be used and tested; in production nothing
 * sends it, which is the open item recorded in the report.
 */
final class PatientLogin
{
    public const TTL_MINUTES = 5;

    public const MAX_ATTEMPTS = 5;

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

    /**
     * Issue a code for this phone, retiring any code still open for it.
     *
     * @return array{code: string, expires_at: string}
     */
    public function issue(string $phone): array
    {
        $code = str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT);
        $expiresAt = now()->addMinutes(self::TTL_MINUTES);

        DB::table('patient_login_codes')
            ->where('phone', $phone)
            ->whereNull('consumed_at')
            ->update(['consumed_at' => now()]);

        DB::table('patient_login_codes')->insert([
            'id' => (string) Str::uuid(),
            'phone' => $phone,
            'code_hash' => hash('sha256', $code),
            'attempts' => 0,
            'expires_at' => $expiresAt,
            'consumed_at' => null,
            'created_at' => now(),
        ]);

        if (! app()->isProduction()) {
            Log::info('patient login code issued', ['phone' => $phone, 'code' => $code]);
        }

        return ['code' => $code, 'expires_at' => $expiresAt->toDateTimeString()];
    }

    /** The user this code signs in, or null when the code is wrong, spent or expired. */
    public function verify(string $phone, string $code): ?User
    {
        $row = DB::table('patient_login_codes')
            ->where('phone', $phone)
            ->whereNull('consumed_at')
            ->orderByDesc('created_at')
            ->first();

        if ($row === null) {
            return null;
        }

        if (now()->greaterThan($row->expires_at) || (int) $row->attempts >= self::MAX_ATTEMPTS) {
            return null;
        }

        if (! hash_equals((string) $row->code_hash, hash('sha256', $code))) {
            DB::table('patient_login_codes')->where('id', $row->id)->increment('attempts');

            return null;
        }

        DB::table('patient_login_codes')->where('id', $row->id)->update(['consumed_at' => now()]);

        return $this->userFor($phone);
    }

    /** The patient record behind this user, created on first sign-in. */
    public function patientFor(User $user): ?object
    {
        $patient = DB::table('patients')->where('user_id', (string) $user->id)->first();

        if ($patient !== null) {
            return $patient;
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

    private function userFor(string $phone): User
    {
        $existing = User::query()->where('phone', $phone)->first();

        if ($existing !== null) {
            if ($existing->account_status !== 'active') {
                $existing->forceFill(['account_status' => 'active', 'phone_verified_at' => now()])->save();
            } elseif ($existing->phone_verified_at === null) {
                $existing->forceFill(['phone_verified_at' => now()])->save();
            }

            return $existing;
        }

        $tail = substr($phone, -4);

        return User::query()->create([
            'name' => 'مريض '.$tail,
            'phone' => $phone,
            'phone_verified_at' => now(),
            'account_status' => 'active',
        ]);
    }
}
