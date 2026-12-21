<?php

declare(strict_types=1);

namespace App\Services;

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
    /**
     * @return array{id: string, verification_status: string}
     */
    public function register(string $userId, string $licenseNumber, ?string $licenseAuthority = null): array
    {
        $licenseNumber = trim($licenseNumber);

        if (preg_match('/^[0-9]{4,60}$/', $licenseNumber) !== 1) {
            throw new InvalidArgumentException('The licence number must be 4 to 60 digits.');
        }

        $profileId = (string) Str::uuid();
        $now = now();

        // The number people read in an address: small, sequential, unique. The UUID above
        // stays the key everything else uses.
        $reference = ((int) DB::table('doctor_profiles')->max('reference')) + 1;

        DB::table('doctor_profiles')->insert([
            'id' => $profileId,
            'user_id' => $userId,
            'reference' => $reference,
            'license_number' => $licenseNumber,
            'license_authority' => $licenseAuthority,
            'verification_status' => 'verified',
            'verified_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return [
            'id' => $profileId,
            'verification_status' => 'verified',
        ];
    }
}
