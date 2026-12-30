<?php

declare(strict_types=1);

namespace App\Medical;

use App\Authorization\ClinicalAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class PatientMedicalFile
{
    public function __construct(private readonly MedicalRecordAttachments $attachments) {}

    /** @return array<string, mixed> */
    public function show(?string $providerId, string $patientId, string $actorId, ?string $purpose = null): array
    {
        $this->authorize($providerId, $patientId, $actorId, $purpose);

        $patient = DB::table('patients')
            ->where('id', $patientId)
            ->first(['id', 'display_name']);

        if ($patient === null) {
            throw new MedicalRefused('patient_not_found', 404);
        }

        $profile = DB::table('patient_medical_profiles')->where('patient_id', $patientId)->first();

        $patientUserId = DB::table('patients')->where('id', $patientId)->value('user_id');
        $doctorProfileId = $patientUserId !== null && (string) $patientUserId === $actorId
            ? null
            : DB::table('doctor_profiles')->where('user_id', $actorId)->value('id');
        $crossProviderConsent = $providerId !== null
            && $purpose !== null
            && app(ClinicalAccess::class)->hasActiveCrossProviderConsent($providerId, $patientId, $actorId, $purpose);

        $visits = DB::table('appointments as a')
            ->leftJoin('medical_records as mr', function ($join): void {
                $join->on('mr.provider_id', '=', 'a.provider_id')
                    ->on('mr.appointment_id', '=', 'a.id');
            })
            ->leftJoin('doctor_profiles as d', 'd.id', '=', 'a.doctor_profile_id')
            ->leftJoin('users as du', 'du.id', '=', 'd.user_id')
            ->when($providerId !== null && ! $crossProviderConsent, fn ($query) => $query->where('a.provider_id', $providerId))
            ->where('a.patient_id', $patientId)
            // A cancelled visit carries nothing: no note, no prescription, no file. It is
            // a line in the appointments screens, not a visit in a medical record, so the
            // record does not list it (owner, 2026-12-30).
            ->whereNotIn('a.status', ['cancelled', 'cancelled_by_patient', 'cancelled_by_provider', 'cancelled_by_platform'])
            // A record is a record of what happened: a booking that has not begun is a
            // plan, and plans are read in the appointments screens. A time that has
            // passed is not enough on its own - a visit nobody arrived for, and nobody
            // wrote up, did not happen, the same way a missed one did not (owner,
            // 2026-12-30). What the record lists is the visit that began: the patient
            // arrived, was seen, or the visit was written up as done.
            ->whereIn('a.status', ['checked_in', 'in_progress', 'completed', 'no_show'])
            // Both halves are asked, because either one alone lies: a status of arrived on
            // a visit dated next week is a desk that pressed the wrong button, and a time
            // that has passed on a visit nobody arrived for is a booking nobody came to.
            ->where('a.starts_at', '<=', now())
            // The file a doctor opens at their own centre is the centre's whole file: the
            // visits of every colleague, not only their own. Opening it at all is the rule
            // in ClinicalAccess and does not change here - this is what the doctor sees
            // once it is open. Hiding a colleague's visits from a doctor who may read the
            // same patient's file helped nobody, and made the history a lie.
            ->orderByDesc('a.starts_at')
            ->get([
                'a.id as appointment_id',
                'a.provider_id as source_provider_id',
                'a.starts_at',
                'a.status',
                'a.doctor_profile_id',
                'du.name as doctor_name',
                'mr.id as record_id',
                'mr.diagnosis',
                'mr.notes',
                'mr.corrects_record_id',
                'mr.created_at as record_created_at',
            ]);

        $attachmentsByRecord = [];
        // The patient reading their own file reads their own files too. The staff route
        // asks the question "may this doctor read this patient at this centre", and the
        // patient's own door has already answered it by being their door: without this
        // branch their file listed no attachment at all, and a visit with an X-ray on it
        // read as a visit with nothing (owner, 2026-12-30).
        $attachments = $providerId !== null && $doctorProfileId !== null
            ? $this->attachments->listForPatientFile($providerId, $patientId, $actorId, $purpose)
            : $this->attachments->listForOwner($patientId, $actorId);

        foreach ($attachments as $attachment) {
            $attachmentsByRecord[(string) $attachment['record_id']][] = $attachment;
        }

        // What was prescribed on each visit, with the signature it carries. A correction
        // is a new prescription pointing at the one it replaces, so the older one stays in
        // the file marked as superseded rather than vanishing: the history of what the
        // patient was told to take is the point of the file.
        $scriptsByVisit = [];
        $visitIds = $visits->pluck('appointment_id')->unique()->values()->all();

        if ($visitIds !== []) {
            $scripts = DB::table('prescriptions as p')
                ->leftJoin('prescription_lines as l', 'l.prescription_id', '=', 'p.id')
                ->leftJoin('users as au', 'au.id', '=', 'p.approved_by_user_id')
                ->whereIn('p.appointment_id', $visitIds)
                ->orderBy('p.created_at')
                ->orderBy('l.position')
                ->get([
                    'p.id as prescription_id',
                    'p.appointment_id',
                    'p.instructions',
                    'p.created_at',
                    'p.corrects_prescription_id',
                    'p.approved_at',
                    'p.approved_by_user_id',
                    'au.name as approved_by_name',
                    'l.drug_name',
                    'l.dose',
                    'l.frequency',
                    'l.duration',
                    'l.quantity',
                    'l.route',
                    'l.instructions as line_instructions',
                    'l.position',
                ]);

            $superseded = [];
            foreach ($scripts as $script) {
                if ($script->corrects_prescription_id !== null) {
                    $superseded[(string) $script->corrects_prescription_id] = true;
                }
            }

            foreach ($scripts->groupBy('prescription_id') as $prescriptionId => $rows) {
                $head = $rows->first();

                $scriptsByVisit[(string) $head->appointment_id][] = [
                    'id' => (string) $prescriptionId,
                    'instructions' => $head->instructions,
                    'created_at' => $head->created_at,
                    'approved_at' => $head->approved_at,
                    'approved_by_name' => $head->approved_by_name,
                    'approved_by_user_id' => $head->approved_by_user_id,
                    'corrects_prescription_id' => $head->corrects_prescription_id,
                    'superseded' => isset($superseded[(string) $prescriptionId]),
                    'lines' => $rows->filter(fn ($row): bool => $row->drug_name !== null)->map(fn ($row): array => [
                        'drug_name' => $row->drug_name,
                        'dose' => $row->dose,
                        'frequency' => $row->frequency,
                        'duration' => $row->duration,
                        'quantity' => $row->quantity,
                        'route' => $row->route,
                        'instructions' => $row->line_instructions,
                        'position' => (int) $row->position,
                    ])->values()->all(),
                ];
            }
        }

        DB::table('patient_medical_file_access_log')->insert([
            'id' => (string) Str::uuid(),
            'patient_id' => $patientId,
            'actor_user_id' => $actorId,
            'provider_id' => $providerId,
            'action' => 'read',
            'purpose' => $purpose,
            'result' => 'allowed',
            'occurred_at' => now(),
        ]);

        return [
            'patient' => ['id' => (string) $patient->id, 'name' => (string) $patient->display_name],
            'profile' => $profile === null ? null : [
                'blood_group' => $profile->blood_group,
                'chronic_conditions' => $this->decode($profile->chronic_conditions),
                'allergies' => $this->decode($profile->allergies),
                'current_medications' => $this->decode($profile->current_medications),
                'emergency_contact_name' => $profile->emergency_contact_name,
                'emergency_contact_phone' => $profile->emergency_contact_phone,
                'emergency_contact_relationship' => $profile->emergency_contact_relationship,
            ],
            'visits' => $visits->groupBy('appointment_id')->map(function ($rows) use ($attachmentsByRecord, $scriptsByVisit): array {
                $first = $rows->first();

                return [
                    'appointment_id' => (string) $first->appointment_id,
                    'source_provider_id' => (string) $first->source_provider_id,
                    'starts_at' => $first->starts_at,
                    'status' => $first->status,
                    'doctor_profile_id' => $first->doctor_profile_id,
                    'doctor_name' => $first->doctor_name,
                    'records' => $rows->filter(fn ($row): bool => $row->record_id !== null)->map(fn ($row): array => [
                        'id' => (string) $row->record_id,
                        'diagnosis' => $row->diagnosis,
                        'notes' => $row->notes,
                        'corrects_record_id' => $row->corrects_record_id,
                        'created_at' => $row->record_created_at,
                        'attachments' => $attachmentsByRecord[(string) $row->record_id] ?? [],
                    ])->values()->all(),
                    'prescriptions' => $scriptsByVisit[(string) $first->appointment_id] ?? [],
                ];
            })->values()
                // A missed visit has nothing behind it either: it is the appointments
                // screens that need it, not the record. It stays here only when the
                // clinic actually wrote something on it (owner, 2026-12-30).
                ->filter(fn (array $visit): bool => $visit['status'] !== 'no_show'
                    || $visit['records'] !== []
                    || $visit['prescriptions'] !== [])
                ->values()
                ->all(),
        ];
    }

    /** @return array<string, mixed> */
    public function showForOwner(string $actorId): array
    {
        $patientId = DB::table('patients')->where('user_id', $actorId)->value('id');
        if ($patientId === null || $patientId === '') {
            throw new MedicalRefused('patient_profile_not_found', 404);
        }

        return $this->show(null, $patientId, $actorId);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{saved: bool}
     */
    public function updateProfile(string $patientId, string $actorId, array $data): array
    {
        $owner = DB::table('patients')->where('id', $patientId)->value('user_id');
        if ($owner === null || (string) $owner !== $actorId) {
            throw new MedicalRefused('not_your_record', 403);
        }

        $now = now();

        DB::transaction(function () use ($patientId, $actorId, $data, $now): void {
            $existing = DB::table('patient_medical_profiles')
                ->where('patient_id', $patientId)
                ->lockForUpdate()
                ->first();

            $values = [
                'blood_group' => array_key_exists('blood_group', $data)
                    ? $data['blood_group']
                    : ($existing->blood_group ?? null),
                'chronic_conditions' => array_key_exists('chronic_conditions', $data)
                    ? json_encode($data['chronic_conditions'], JSON_THROW_ON_ERROR)
                    : ($existing->chronic_conditions ?? '[]'),
                'allergies' => array_key_exists('allergies', $data)
                    ? json_encode($data['allergies'], JSON_THROW_ON_ERROR)
                    : ($existing->allergies ?? '[]'),
                'current_medications' => array_key_exists('current_medications', $data)
                    ? json_encode($data['current_medications'], JSON_THROW_ON_ERROR)
                    : ($existing->current_medications ?? '[]'),
                'emergency_contact_name' => array_key_exists('emergency_contact_name', $data)
                    ? $data['emergency_contact_name']
                    : ($existing->emergency_contact_name ?? null),
                'emergency_contact_phone' => array_key_exists('emergency_contact_phone', $data)
                    ? $data['emergency_contact_phone']
                    : ($existing->emergency_contact_phone ?? null),
                'emergency_contact_relationship' => array_key_exists('emergency_contact_relationship', $data)
                    ? $data['emergency_contact_relationship']
                    : ($existing->emergency_contact_relationship ?? null),
                'updated_by_user_id' => $actorId,
                'updated_at' => $now,
            ];

            if ($existing === null) {
                DB::table('patient_medical_profiles')->insert($values + [
                    'patient_id' => $patientId,
                    'created_at' => $now,
                ]);
            } else {
                DB::table('patient_medical_profiles')
                    ->where('patient_id', $patientId)
                    ->update($values);
            }
        });

        DB::table('patient_medical_file_access_log')->insert([
            'id' => (string) Str::uuid(),
            'patient_id' => $patientId,
            'actor_user_id' => $actorId,
            'provider_id' => null,
            'action' => 'update_profile',
            'purpose' => null,
            'result' => 'allowed',
            'occurred_at' => $now,
        ]);

        return ['saved' => true];
    }

    private function authorize(?string $providerId, string $patientId, string $actorId, ?string $purpose = null): void
    {
        if (! DB::table('patients')->where('id', $patientId)->exists()) {
            throw new MedicalRefused('patient_not_found', 404);
        }

        if (app(ClinicalAccess::class)->mayReadPatientFile($providerId, $patientId, $actorId, $purpose) === false) {
            $auditProviderId = $providerId !== null
                && DB::table('providers')->where('id', $providerId)->exists()
                    ? $providerId
                    : null;

            DB::table('patient_medical_file_access_log')->insert([
                'id' => (string) Str::uuid(),
                'patient_id' => $patientId,
                'actor_user_id' => $actorId,
                'provider_id' => $auditProviderId,
                'action' => 'read',
                'purpose' => $purpose,
                'result' => 'denied',
                'occurred_at' => now(),
            ]);

            throw new MedicalRefused('clinical_access_refused', 403);
        }
    }

    /** @return array<int|string, mixed> */
    private function decode(mixed $value): array
    {
        if (is_string($value) === false || $value === '') {

            return [];
        }
        $decoded = json_decode($value, true);

        return is_array($decoded) ? $decoded : [];
    }
}
