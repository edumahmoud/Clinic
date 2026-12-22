<?php

declare(strict_types=1);

namespace App\Medical;

use App\Support\FeatureGate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class PatientMedicalFileConsents
{
    /**
     * The patient grants one doctor at one provider a stated purpose.
     *
     * @return array<string, mixed>
     */
    public function grant(
        string $patientId,
        string $patientUserId,
        string $providerId,
        string $doctorUserId,
        string $purpose,
    ): array {
        $this->assertOwner($patientId, $patientUserId);
        $this->assertSharingEnabled();

        if (! DB::table('providers')->where('id', $providerId)->where('status', 'active')->exists()) {
            throw new MedicalRefused('consent_provider_not_found', 404);
        }

        $doctor = DB::table('doctor_profiles as d')
            ->join('doctor_affiliations as a', 'a.doctor_profile_id', '=', 'd.id')
            ->where('d.user_id', $doctorUserId)
            ->where('a.provider_id', $providerId)
            ->where('a.status', 'active')
            ->where('a.verification_status', 'verified')
            ->first(['d.id as doctor_profile_id']);

        if ($doctor === null) {
            throw new MedicalRefused('consent_doctor_not_active_at_provider', 422);
        }

        return DB::transaction(function () use (
            $patientId,
            $patientUserId,
            $providerId,
            $doctorUserId,
            $purpose,
            $doctor,
        ): array {
            $existing = DB::table('patient_medical_file_consents')
                ->where('patient_id', $patientId)
                ->where('provider_id', $providerId)
                ->where('doctor_profile_id', (string) $doctor->doctor_profile_id)
                ->where('purpose', $purpose)
                ->whereNull('revoked_at')
                ->lockForUpdate()
                ->first();

            if ($existing !== null) {
                return $this->present((array) $existing);
            }

            $id = (string) Str::uuid();
            $now = now();

            DB::table('patient_medical_file_consents')->insert([
                'id' => $id,
                'patient_id' => $patientId,
                'provider_id' => $providerId,
                'doctor_profile_id' => (string) $doctor->doctor_profile_id,
                'doctor_user_id' => $doctorUserId,
                'granted_by_user_id' => $patientUserId,
                'purpose' => $purpose,
                'granted_at' => $now,
                'revoked_at' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $this->log($patientId, $patientUserId, $providerId, 'consent_granted', $purpose);

            $row = DB::table('patient_medical_file_consents')->where('id', $id)->first();

            return $this->present((array) $row);
        });
    }

    /**
     * Resolve the public centre code and the doctor's licence before the patient grants access.
     *
     * @return array{provider_id: string, provider_name: string, doctor_user_id: string, doctor_name: string, doctor_license: string}
     */
    public function preview(string $patientId, string $patientUserId, string $providerCode, string $doctorLicense): array
    {
        $this->assertOwner($patientId, $patientUserId);
        $this->assertSharingEnabled();

        $provider = DB::table('providers')
            ->where('public_code', strtolower(trim($providerCode)))
            ->where('status', 'active')
            ->first(['id', 'display_name']);

        if ($provider === null) {
            throw new MedicalRefused('consent_provider_not_found', 404);
        }

        $doctor = DB::table('doctor_profiles as d')
            ->join('doctor_affiliations as a', 'a.doctor_profile_id', '=', 'd.id')
            ->join('users as u', 'u.id', '=', 'd.user_id')
            ->where('d.license_number', trim($doctorLicense))
            ->where('a.provider_id', (string) $provider->id)
            ->where('a.status', 'active')
            ->where('a.verification_status', 'verified')
            ->first(['d.user_id', 'd.license_number', 'u.name']);

        if ($doctor === null) {
            throw new MedicalRefused('consent_doctor_not_active_at_provider', 404);
        }

        $this->log($patientId, $patientUserId, (string) $provider->id, 'consent_preview');

        return [
            'provider_id' => (string) $provider->id,
            'provider_name' => (string) $provider->display_name,
            'doctor_user_id' => (string) $doctor->user_id,
            'doctor_name' => (string) $doctor->name,
            'doctor_license' => (string) $doctor->license_number,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listForPatient(string $patientId, string $patientUserId): array
    {
        $this->assertOwner($patientId, $patientUserId);

        return DB::table('patient_medical_file_consents as c')
            ->join('providers as p', 'p.id', '=', 'c.provider_id')
            ->join('users as u', 'u.id', '=', 'c.doctor_user_id')
            ->where('c.patient_id', $patientId)
            ->orderByDesc('c.granted_at')
            ->get([
                'c.id',
                'c.provider_id',
                'p.display_name as provider_name',
                'c.doctor_user_id',
                'u.name as doctor_name',
                'c.purpose',
                'c.granted_at',
                'c.revoked_at',
            ])
            ->map(static fn (object $row): array => [
                'id' => (string) $row->id,
                'provider_id' => (string) $row->provider_id,
                'provider_name' => (string) $row->provider_name,
                'doctor_user_id' => (string) $row->doctor_user_id,
                'doctor_name' => (string) $row->doctor_name,
                'purpose' => (string) $row->purpose,
                'granted_at' => (string) $row->granted_at,
                'revoked_at' => $row->revoked_at === null ? null : (string) $row->revoked_at,
                'active' => $row->revoked_at === null,
            ])
            ->all();
    }

    /** @return array{revoked: bool} */
    public function revoke(string $patientId, string $patientUserId, string $consentId): array
    {
        $this->assertOwner($patientId, $patientUserId);

        return DB::transaction(function () use ($patientId, $patientUserId, $consentId): array {
            $consent = DB::table('patient_medical_file_consents')
                ->where('id', $consentId)
                ->where('patient_id', $patientId)
                ->lockForUpdate()
                ->first();

            if ($consent === null) {
                throw new MedicalRefused('consent_not_found', 404);
            }

            if ($consent->revoked_at !== null) {
                return ['revoked' => true];
            }

            $now = now();
            DB::table('patient_medical_file_consents')
                ->where('id', $consentId)
                ->where('patient_id', $patientId)
                ->whereNull('revoked_at')
                ->update(['revoked_at' => $now, 'updated_at' => $now]);

            $this->log($patientId, $patientUserId, (string) $consent->provider_id, 'consent_revoked', (string) $consent->purpose);

            return ['revoked' => true];
        });
    }

    private function assertSharingEnabled(): void
    {
        if (! FeatureGate::enabled('G-03')) {
            throw new MedicalRefused('record_sharing_disabled', 503);
        }
    }

    private function assertOwner(string $patientId, string $patientUserId): void
    {
        $owner = DB::table('patients')->where('id', $patientId)->value('user_id');

        if ($owner === null || (string) $owner !== $patientUserId) {
            throw new MedicalRefused('not_your_record', 403);
        }
    }

    private function log(string $patientId, string $actorId, string $providerId, string $action, ?string $purpose = null): void
    {
        DB::table('patient_medical_file_access_log')->insert([
            'id' => (string) Str::uuid(),
            'patient_id' => $patientId,
            'actor_user_id' => $actorId,
            'provider_id' => $providerId,
            'action' => $action,
            'purpose' => $purpose,
            'result' => 'allowed',
            'occurred_at' => now(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function present(array $row): array
    {
        return [
            'id' => (string) $row['id'],
            'provider_id' => (string) $row['provider_id'],
            'doctor_user_id' => (string) $row['doctor_user_id'],
            'purpose' => (string) $row['purpose'],
            'granted_at' => (string) $row['granted_at'],
            'revoked_at' => $row['revoked_at'] === null ? null : (string) $row['revoked_at'],
        ];
    }
}
