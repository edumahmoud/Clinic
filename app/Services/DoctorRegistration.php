<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Registers a doctor profile for an existing user.
 *
 * Registration is the verification step in this product: no external council or
 * syndicate check exists, and the licence number is a required field stored as
 * given. Whether a provider administrator must activate the profile is a
 * configuration decision (config/identity.php), so the same code supports both
 * policies without a schema change.
 */
final class DoctorRegistration
{
    /**
     * @return array{id: string, verification_status: string}
     */
    public function register(string $userId, string $licenseNumber, string $licenseAuthority): array
    {
        $approvalRequired = (bool) config('identity.doctor_approval_required', true);

        $profileId = (string) Str::uuid();
        $now = now();

        DB::table('doctor_profiles')->insert([
            'id' => $profileId,
            'user_id' => $userId,
            'license_number' => $licenseNumber,
            'license_authority' => $licenseAuthority,
            'verification_status' => $approvalRequired ? 'pending' : 'verified',
            'verified_at' => $approvalRequired ? null : $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return [
            'id' => $profileId,
            'verification_status' => $approvalRequired ? 'pending' : 'verified',
        ];
    }

    /**
     * Provider administrator activation. Only a `pending` profile can be
     * activated; an already verified or rejected profile is left untouched.
     */
    public function activate(string $doctorProfileId): bool
    {
        $updated = DB::table('doctor_profiles')
            ->where('id', $doctorProfileId)
            ->where('verification_status', 'pending')
            ->update([
                'verification_status' => 'verified',
                'verified_at' => now(),
                'updated_at' => now(),
            ]);

        return $updated === 1;
    }
}
