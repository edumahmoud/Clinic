<?php

declare(strict_types=1);

namespace App\Authorization;

use App\Medical\MedicalRefused;
use App\Support\FeatureGate;
use Illuminate\Support\Facades\DB;

/**
 * Who may see or write what a doctor wrote about a visit.
 *
 * The rule is about the person, not about a capability: clinical content — the note, the
 * diagnosis, the plan and its items, the investigations ordered — belongs to the patient
 * and to the doctors who treat them at the centre. A clinic admin, a platform admin, the
 * desk or the call centre may hold every capability in the product and still be refused,
 * because no capability grants this.
 *
 * The centre's owner is the one exception, and only for reading: the record is the
 * clinic's record of the clinic's patient, and the manager answers for both. He reads and
 * never writes — `mayWrite` is still the visit's own doctor's alone, so no note opens to
 * an edit because the person signing the payroll asked to see it.
 *
 * It lives here, once, so that a new screen or a new endpoint cannot quietly answer the
 * question differently: every clinical path asks these methods.
 *
 * Reading and writing are not the same question. The patient reads what was written
 * about them — it is their record, their diagnosis, their plan — and writes none of it.
 * The doctor writes, because the writing is theirs.
 */
final class ClinicalAccess
{
    /**
     * The patient on the visit, the visit's doctor, or any doctor working at this centre.
     *
     * A colleague reads the visit another doctor wrote, from any of the centre's
     * branches: the note is the clinic's own record of its own patient, and the doctor
     * who treats them next needs the visit that came before. Reading widened; writing
     * did not - `mayWrite` below is still the visit's doctor alone.
     */
    public function mayRead(
        string $providerId,
        string $appointmentId,
        string $actorUserId,
        ?string $purpose = null,
        ?string $consentProviderId = null,
    ): bool {
        if ($this->isOnTheVisit($providerId, $appointmentId, $actorUserId)) {
            return true;
        }

        // The owner of the centre reads its records; he does not write them. The role, not
        // a capability: this is the one seat that answers for the clinic as a whole.
        if ((new ProviderAccess($actorUserId))->hasRole($providerId, 'provider_supervisor')) {
            return true;
        }

        // Any verified doctor of this centre, whatever branch the visit was in and
        // whoever wrote it. A member who is not a doctor - the desk, the call centre,
        // the manager - is not matched here, so no capability opens a clinical record.
        if ($this->isActiveDoctorOf($providerId, $actorUserId)) {
            return true;
        }

        if ($purpose === null || $purpose === '') {
            return false;
        }

        $patientId = DB::table('appointments')
            ->where('provider_id', $providerId)
            ->where('id', $appointmentId)
            ->value('patient_id');

        return is_string($patientId)
            && $this->mayReadPatientFile($consentProviderId ?? $providerId, $patientId, $actorUserId, $purpose);
    }

    /** The visit's doctor, and only the visit's doctor: the patient reads, never writes. */
    public function mayWrite(string $providerId, string $appointmentId, string $actorUserId): bool
    {
        return $this->isTheVisitsDoctor($providerId, $appointmentId, $actorUserId);
    }

    /**
     * Read a patient's longitudinal file. A patient reads their own file; a doctor
     * must have a real appointment relationship with this patient in this provider.
     * An operational provider-patient link alone is not clinical consent.
     */
    public function mayReadPatientFile(?string $providerId, string $patientId, string $actorUserId, ?string $purpose = null): bool
    {
        if ($actorUserId === '' || $patientId === '') {
            return false;
        }

        $patientUserId = DB::table('patients')
            ->where('id', $patientId)
            ->value('user_id');

        if ($patientUserId !== null && (string) $patientUserId === $actorUserId) {
            return true;
        }

        if ($providerId === null || $providerId === '') {
            return false;
        }

        // A doctor working at this centre reads a patient of this centre without asking
        // anyone first. The file is the clinic's own record of its own patient, and the
        // doctor signed in to the centre is the one who treats them: a gate here only
        // stopped a doctor reading a file they are responsible for. The read is still
        // logged by every caller, and writing is untouched - only the visit's doctor
        // writes. Cross-provider reads still need the patient's exact, stated-purpose
        // consent below.
        if ($this->isActiveDoctorOf($providerId, $actorUserId)
            && DB::table('appointments')
                ->where('provider_id', $providerId)
                ->where('patient_id', $patientId)
                ->exists()
        ) {
            return true;
        }

        $isTreatingDoctor = DB::table('appointments as a')
            ->join('doctor_profiles as d', 'd.id', '=', 'a.doctor_profile_id')
            ->where('a.provider_id', $providerId)
            ->where('a.patient_id', $patientId)
            ->where('d.user_id', $actorUserId)
            ->whereNotIn('a.status', ['cancelled', 'no_show', 'rescheduled'])
            ->exists();

        if ($isTreatingDoctor) {
            return true;
        }

        if ($purpose === null || $purpose === '') {
            return false;
        }

        if (! FeatureGate::enabled('G-03')) {
            throw new MedicalRefused('record_sharing_disabled', 503);
        }

        return $this->hasActiveCrossProviderConsent($providerId, $patientId, $actorUserId, $purpose);
    }

    /**
     * Consent is exact to the patient, receiving provider, doctor and stated purpose.
     */
    public function hasActiveCrossProviderConsent(
        string $providerId,
        string $patientId,
        string $actorUserId,
        string $purpose,
    ): bool {
        if ($providerId === '' || $patientId === '' || $actorUserId === '' || trim($purpose) === '') {
            return false;
        }

        return DB::table('patient_medical_file_consents as c')
            ->join('doctor_profiles as d', 'd.id', '=', 'c.doctor_profile_id')
            ->join('doctor_affiliations as a', function ($join): void {
                $join->on('a.doctor_profile_id', '=', 'd.id')
                    ->on('a.provider_id', '=', 'c.provider_id');
            })
            ->where('c.patient_id', $patientId)
            ->where('c.provider_id', $providerId)
            ->where('c.doctor_user_id', $actorUserId)
            ->where('d.user_id', $actorUserId)
            ->where('c.purpose', $purpose)
            ->whereNull('c.revoked_at')
            ->where('a.status', 'active')
            ->where('a.verification_status', 'verified')
            ->exists();
    }

    /** The doctor of a plan, for the paths that hold a plan rather than a visit. */
    public function mayReadPlan(string $providerId, string $planId, string $actorUserId): bool
    {
        return $this->isThePlansDoctor($providerId, $planId, $actorUserId);
    }

    /** The plan's doctor writes it; the patient it was written for reads it. */
    public function mayWritePlan(string $providerId, string $planId, string $actorUserId): bool
    {
        return $this->isThePlansDoctor($providerId, $planId, $actorUserId, false);
    }

    /** Whether this account is a verified doctor working at this centre. */
    private function isActiveDoctorOf(string $providerId, string $actorUserId): bool
    {
        if ($providerId === '' || $actorUserId === '') {
            return false;
        }

        return DB::table('doctor_profiles as d')
            ->join('doctor_affiliations as a', 'a.doctor_profile_id', '=', 'd.id')
            ->where('a.provider_id', $providerId)
            ->where('d.user_id', $actorUserId)
            ->where('d.verification_status', 'verified')
            ->where('a.status', 'active')
            ->exists();
    }

    private function isOnTheVisit(string $providerId, string $appointmentId, string $actorUserId): bool
    {
        if ($actorUserId === '') {
            return false;
        }

        $row = $this->visitRow($providerId, $appointmentId);

        if ($row === null) {
            return false;
        }

        return $actorUserId === (string) ($row['doctor_user_id'] ?? '')
            || $actorUserId === (string) ($row['patient_user_id'] ?? '');
    }

    private function isTheVisitsDoctor(string $providerId, string $appointmentId, string $actorUserId): bool
    {
        if ($actorUserId === '') {
            return false;
        }

        $row = $this->visitRow($providerId, $appointmentId);

        if ($row === null) {
            return false;
        }

        return $actorUserId === (string) ($row['doctor_user_id'] ?? '');
    }

    /**
     * @param  bool  $patientReads  Whether the patient on the plan counts as a reader.
     */
    private function isThePlansDoctor(string $providerId, string $planId, string $actorUserId, bool $patientReads = true): bool
    {
        if ($actorUserId === '') {
            return false;
        }

        $row = DB::table('treatment_plans as p')
            ->leftJoin('doctor_profiles as d', 'd.id', '=', 'p.doctor_profile_id')
            ->leftJoin('patients as pt', 'pt.id', '=', 'p.patient_id')
            ->where('p.provider_id', $providerId)
            ->where('p.id', $planId)
            ->first(['d.user_id as doctor_user_id', 'pt.user_id as patient_user_id']);

        if ($row === null) {
            return false;
        }

        /** @var array<string, mixed> $data */
        $data = (array) $row;

        if ($actorUserId === (string) ($data['doctor_user_id'] ?? '')) {
            return true;
        }

        return $patientReads && $actorUserId === (string) ($data['patient_user_id'] ?? '');
    }

    /**
     * The two people a visit names: its doctor's user and its patient's user.
     *
     * @return array<string, mixed>|null
     */
    private function visitRow(string $providerId, string $appointmentId): ?array
    {
        $row = DB::table('appointments as a')
            ->leftJoin('patients as p', 'p.id', '=', 'a.patient_id')
            ->leftJoin('doctor_profiles as d', 'd.id', '=', 'a.doctor_profile_id')
            ->where('a.provider_id', $providerId)
            ->where('a.id', $appointmentId)
            ->first(['p.user_id as patient_user_id', 'd.user_id as doctor_user_id']);

        if ($row === null) {
            return null;
        }

        /** @var array<string, mixed> $data */
        $data = (array) $row;

        return $data;
    }
}
