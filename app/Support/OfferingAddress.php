<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * One offering's address, written as the place it is.
 *
 * An offering is a doctor working a service at a branch, so its address says exactly
 * that: the centre's name, the doctor's name, the service's code, the branch's code. No
 * identifier, and nothing invented — each part is a name the row already carries.
 */
final class OfferingAddress
{
    /**
     * The four parts of an offering's address.
     *
     * @return array{provider: string, doctor: string, service: string, branch: string}|null
     */
    public static function parts(string $providerId, string $offeringId): ?array
    {
        $row = DB::table('doctor_service_branches as o')
            ->leftJoin('provider_services as s', 's.id', '=', 'o.provider_service_id')
            ->leftJoin('branches as b', 'b.id', '=', 'o.branch_id')
            ->where('o.provider_id', $providerId)
            ->where('o.id', $offeringId)
            ->first(['o.id', 'o.doctor_profile_id', 's.service_code', 'b.code']);

        if ($row === null) {
            return null;
        }

        /** @var array<string, mixed> $offering */
        $offering = (array) $row;

        return [
            'provider' => ProviderSlug::of($providerId),
            'doctor' => DoctorSlug::of((string) $offering['doctor_profile_id']),
            'service' => strtolower((string) ($offering['service_code'] ?? '')),
            'branch' => strtolower((string) ($offering['code'] ?? '')),
        ];
    }

    /**
     * The offering four names point at, or null when they point at nothing.
     */
    public static function resolve(string $providerId, string $doctorSlug, string $serviceCode, string $branchCode): ?string
    {
        $doctorId = DoctorSlug::idFor($doctorSlug);

        if ($doctorId === null) {
            return null;
        }

        $id = DB::table('doctor_service_branches as o')
            ->join('provider_services as s', 's.id', '=', 'o.provider_service_id')
            ->join('branches as b', 'b.id', '=', 'o.branch_id')
            ->where('o.provider_id', $providerId)
            ->where('o.doctor_profile_id', $doctorId)
            ->whereRaw('lower(s.service_code) = ?', [strtolower($serviceCode)])
            ->whereRaw('lower(b.code) = ?', [strtolower($branchCode)])
            ->value('o.id');

        return is_string($id) ? $id : null;
    }
}
