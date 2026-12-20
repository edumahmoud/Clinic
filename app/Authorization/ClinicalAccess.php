<?php

declare(strict_types=1);

namespace App\Authorization;

use Illuminate\Support\Facades\DB;

/**
 * Who may see or write what a doctor wrote about a visit.
 *
 * The rule is about the person, not about a capability: clinical content — the note, the
 * diagnosis, the plan and its items, the investigations ordered — belongs to the patient
 * and to that visit's doctor. The centre does not read it. A clinic admin, a supervisor,
 * a platform admin or the desk may hold every capability in the product and still be
 * refused, because no capability grants this.
 *
 * It lives here, once, so that a new screen or a new endpoint cannot quietly answer the
 * question differently: every clinical path asks these two methods.
 */
final class ClinicalAccess
{
    /** The patient on the visit, or the doctor the visit belongs to. Nobody else. */
    public function mayRead(string $providerId, string $appointmentId, string $actorUserId): bool
    {
        return $this->isOnTheVisit($providerId, $appointmentId, $actorUserId);
    }

    public function mayWrite(string $providerId, string $appointmentId, string $actorUserId): bool
    {
        return $this->isOnTheVisit($providerId, $appointmentId, $actorUserId);
    }

    /** The doctor of a plan, for the paths that hold a plan rather than a visit. */
    public function mayReadPlan(string $providerId, string $planId, string $actorUserId): bool
    {
        return $this->isThePlansDoctor($providerId, $planId, $actorUserId);
    }

    public function mayWritePlan(string $providerId, string $planId, string $actorUserId): bool
    {
        return $this->isThePlansDoctor($providerId, $planId, $actorUserId);
    }

    private function isOnTheVisit(string $providerId, string $appointmentId, string $actorUserId): bool
    {
        if ($actorUserId === '') {
            return false;
        }

        $row = DB::table('appointments as a')
            ->leftJoin('patients as p', 'p.id', '=', 'a.patient_id')
            ->leftJoin('doctor_profiles as d', 'd.id', '=', 'a.doctor_profile_id')
            ->where('a.provider_id', $providerId)
            ->where('a.id', $appointmentId)
            ->first(['p.user_id as patient_user_id', 'd.user_id as doctor_user_id']);

        if ($row === null) {
            return false;
        }

        /** @var array<string, mixed> $data */
        $data = (array) $row;

        return $actorUserId === (string) ($data['doctor_user_id'] ?? '')
            || $actorUserId === (string) ($data['patient_user_id'] ?? '');
    }

    private function isThePlansDoctor(string $providerId, string $planId, string $actorUserId): bool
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

        return $actorUserId === (string) ($data['doctor_user_id'] ?? '')
            || $actorUserId === (string) ($data['patient_user_id'] ?? '');
    }
}
