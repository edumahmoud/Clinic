<?php

declare(strict_types=1);

namespace App\Auth;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * A patient creates their own account: a name, a mobile number and a password.
 *
 * The account written here is a patient account and nothing else. It holds no clinic
 * membership and no platform grant, so the token it is handed reaches the patient's own
 * routes and no clinic screen: a role is never something a self-registration chooses.
 * The number is stored unverified - the password proves the account, the WhatsApp code
 * proves the number - and the patient record is written in the same transaction, so an
 * account never exists without the record its screens read.
 *
 * The unique key on users.phone is the real guard against two accounts for one number;
 * the read before it only turns the race into the same refusal as the ordinary case.
 */
final class PatientRegistration
{
    public function __construct(private readonly PatientLogin $codes) {}

    /**
     * @return array{user: User, patient: object}
     *
     * @throws PatientLoginRefused when the number cannot be registered
     */
    public function register(string $name, string $phone, string $password): array
    {
        $normalized = $this->codes->normalize($phone);

        if ($normalized === null) {
            throw new PatientLoginRefused('phone_invalid', 422);
        }

        $name = trim($name);

        try {
            $user = DB::transaction(function () use ($name, $normalized, $password): User {
                $taken = DB::table('users')->where('phone', $normalized)->value('id');

                if ($taken !== null) {
                    throw new PatientLoginRefused('phone_taken', 422);
                }

                $now = now();

                $user = User::query()->create([
                    'name' => $name,
                    'phone' => $normalized,
                    'password' => Hash::make($password),
                    'account_status' => 'active',
                ]);

                DB::table('patients')->insert([
                    'id' => (string) Str::uuid(),
                    'user_id' => (string) $user->id,
                    'display_name' => $name,
                    'phone' => $normalized,
                    'locale' => 'ar',
                    'status' => 'active',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                return $user;
            });
        } catch (QueryException) {
            // Two registrations for one number raced past the read above; the unique
            // key refused the second one, and the caller is told what the first was.
            throw new PatientLoginRefused('phone_taken', 422);
        }

        $patient = DB::table('patients')->where('user_id', (string) $user->id)->first();

        if ($patient === null) {
            throw new PatientLoginRefused('registration_failed', 500);
        }

        return ['user' => $user, 'patient' => $patient];
    }
}
