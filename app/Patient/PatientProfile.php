<?php

declare(strict_types=1);

namespace App\Patient;

use App\Auth\PatientLogin;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * The patient's own record, written in one place.
 *
 * Two screens collect a name and a phone number from a patient - the profile screen
 * and the booking page - and both must write the same shape: a trimmed name, a phone
 * normalised to E.164, and a number that does not already belong to another account.
 * A raw string from a form is never a contact record.
 */
final class PatientProfile
{
    public function __construct(private readonly PatientLogin $login) {}

    public function forUser(string $userId): ?object
    {
        return DB::table('patients')->where('user_id', $userId)->first();
    }

    /**
     * The name and the number the clinic will read at the desk.
     *
     * @return array{display_name: string, phone: string|null}
     *
     * @throws PatientContactRefused
     */
    public function saveContact(string $userId, string $name, ?string $phone): array
    {
        $displayName = trim($name);

        if ($displayName === '') {
            throw new PatientContactRefused('display_name_required');
        }

        $normalized = null;

        if ($phone !== null && trim($phone) !== '') {
            $normalized = $this->login->normalize($phone);

            if ($normalized === null) {
                throw new PatientContactRefused('phone_invalid');
            }

            $taken = DB::table('users')
                ->where('phone', $normalized)
                ->where('id', '!=', $userId)
                ->exists();

            if ($taken) {
                throw new PatientContactRefused('phone_taken');
            }
        }

        DB::table('patients')->where('user_id', $userId)->update([
            'display_name' => $displayName,
            'phone' => $normalized,
            'updated_at' => now(),
        ]);

        return ['display_name' => $displayName, 'phone' => $normalized];
    }
}
