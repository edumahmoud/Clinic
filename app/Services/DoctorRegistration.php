<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Registers a doctor profile for an existing user.
 *
 * The owner decided that registration on the platform is the verification step:
 * there is no external syndicate or council integration, no provider approval
 * queue, and the doctor is active as soon as registration completes. The licence
 * number is a required numeric field with a unique constraint.
 *
 * What a doctor may then do is still decided by the tenant gate: an active
 * account, a recorded licence number, and the role and capability grants that
 * ProviderAccess resolves from the database.
 */
final class DoctorRegistration
{
    /** How many times a collided number is read again before the failure is reported. */
    private const NUMBER_ATTEMPTS = 5;

    /**
     * A profile with the licence, or one waiting for it.
     *
     * A centre may hire a doctor before the syndicate's paperwork reaches it, so the
     * profile exists either way: without the number it is `pending`, and the centre can
     * see that the doctor is hired but not yet able to take visits. The number is what
     * makes it `verified`, and `verified` is what the clinical and consent rules read.
     *
     * @return array{id: string, verification_status: string}
     */
    public function register(string $userId, ?string $licenseNumber, ?string $licenseAuthority = null): array
    {
        $licenseNumber = $licenseNumber === null ? null : trim($licenseNumber);

        if ($licenseNumber === '') {
            $licenseNumber = null;
        }

        if ($licenseNumber !== null && preg_match('/^[0-9]{4,60}$/', $licenseNumber) !== 1) {
            throw new InvalidArgumentException('The licence number must be 4 to 60 digits.');
        }

        $status = $licenseNumber === null ? 'pending' : 'verified';

        $profileId = (string) Str::uuid();
        $now = now();

        // The number people read in an address: small, sequential, unique. The UUID above
        // stays the key everything else uses.
        //
        // Two registrations that read the same "next number" would collide, and the unique
        // index would refuse one of them - a hire failing because somebody else was hired
        // at the same moment. The index is the truth, so the loser reads the number again
        // and tries once more; the loop is bounded because a collision that never clears is
        // a real fault, not a race.
        $attempt = 0;

        while (true) {
            $reference = ((int) DB::table('doctor_profiles')->max('reference')) + 1;

            try {
                DB::table('doctor_profiles')->insert([
                    'id' => $profileId,
                    'user_id' => $userId,
                    'reference' => $reference,
                    'license_number' => $licenseNumber,
                    'license_authority' => $licenseAuthority,
                    'verification_status' => $status,
                    'verified_at' => $licenseNumber === null ? null : $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                break;
            } catch (QueryException $refused) {
                $attempt++;

                // Only the number's own key is worth another try: a repeated licence number
                // is the caller's mistake and is answered as one.
                if ($attempt >= self::NUMBER_ATTEMPTS || ! str_contains($refused->getMessage(), 'doctor_profiles_reference_unique')) {
                    throw $refused;
                }
            }
        }

        return [
            'id' => $profileId,
            'verification_status' => $status,
        ];
    }
}
