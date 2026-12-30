<?php

declare(strict_types=1);

namespace App\Medical;

use App\Authorization\ClinicalAccess;
use App\Notifications\Outbox;
use App\Notifications\Recipients;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The clinical note of one visit.
 *
 * The visit's doctor writes it and adds corrections; the patient on the visit reads
 * their own record. Nobody else does either, whatever capability they hold: the centre
 * reads visit-level data, not what was written in the room. Nothing here updates a row:
 * a correction is a new record that points at the one it corrects, so the original
 * stays exactly as written.
 */
final class MedicalRecords
{
    /**
     * @param  array{diagnosis?: string|null, notes?: string|null}  $attributes
     * @return array<string, mixed>
     */
    public function write(string $providerId, string $appointmentId, string $actorId, array $attributes): array
    {
        $appointment = $this->appointment($providerId, $appointmentId);

        $this->assertAuthor($providerId, $appointment, $actorId);

        $exists = DB::table('medical_records')
            ->where('provider_id', $providerId)
            ->where('appointment_id', $appointmentId)
            ->whereNull('corrects_record_id')
            ->exists();

        if ($exists) {
            throw new MedicalRefused('medical_record_exists', 409);
        }

        $this->insert($providerId, $appointment, null, $attributes);

        Outbox::record(
            Outbox::MEDICAL_RECORD_WRITTEN,
            'appointment',
            $appointmentId,
            [
                'appointment_id' => $appointmentId,
                'doctor_profile_id' => $appointment['doctor_profile_id'],
                'patient_name' => DB::table('patients')->where('id', (string) $appointment['patient_id'])->value('display_name'),
            ],
            [Recipients::patientUser((string) $appointment['patient_id'])],
            $providerId,
        );

        return $this->chain($providerId, $appointmentId);
    }

    /**
     * @param  array{diagnosis?: string|null, notes?: string|null}  $attributes
     * @return array<string, mixed>
     */
    public function correct(string $providerId, string $recordId, string $actorId, array $attributes): array
    {
        $appointmentId = DB::transaction(function () use ($providerId, $recordId, $actorId, $attributes): string {
            $record = DB::table('medical_records')
                ->where('provider_id', $providerId)
                ->where('id', $recordId)
                ->lockForUpdate()
                ->first();

            if ($record === null) {
                throw new MedicalRefused('medical_record_not_found', 404);
            }

            /** @var array<string, mixed> $row */
            $row = (array) $record;
            $appointment = $this->appointment($providerId, (string) $row['appointment_id']);

            $this->assertAuthor($providerId, $appointment, $actorId);

            // A correction corrects the newest version of the note, never an older one:
            // the chain has exactly one tip, and this is it.
            $tip = $this->tipId($providerId, (string) $row['appointment_id']);

            if ($tip !== $recordId) {
                throw new MedicalRefused('correction_must_target_the_latest_record', 409);
            }

            $this->insert($providerId, $appointment, $recordId, $attributes);

            return (string) $row['appointment_id'];
        });

        return $this->chain($providerId, $appointmentId);
    }

    /**
     * The newest record of an appointment's chain: the one no other record corrects.
     */
    private function tipId(string $providerId, string $appointmentId): ?string
    {
        $tip = DB::table('medical_records')
            ->where('provider_id', $providerId)
            ->where('appointment_id', $appointmentId)
            ->whereNotExists(function ($query): void {
                $query->select(DB::raw(1))
                    ->from('medical_records as correction')
                    ->whereColumn('correction.provider_id', 'medical_records.provider_id')
                    ->whereColumn('correction.corrects_record_id', 'medical_records.id');
            })
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->value('id');

        return $tip === null ? null : (string) $tip;
    }

    /**
     * @return array<string, mixed>
     */
    public function forStaff(string $providerId, string $appointmentId, string $actorId): array
    {
        $appointment = $this->appointment($providerId, $appointmentId);

        // The visit's doctor, or the patient it belongs to. No capability grants this:
        // a clinic admin holding every capability in the product is refused here.
        if (! app(ClinicalAccess::class)->mayRead($providerId, $appointmentId, $actorId)) {
            throw new MedicalRefused('clinical_access_refused', 403);
        }

        $chain = $this->chain($providerId, (string) $appointment['id']);

        $this->logAccess(
            $providerId,
            (string) $appointment['id'],
            $actorId,
            $this->roleFor($appointment, $actorId),
            (string) ($chain['current']['id'] ?? ''),
        );

        return $chain;
    }

    /**
     * @return array<string, mixed>
     */
    public function forPatient(string $appointmentId, string $actorId): array
    {
        $appointment = DB::table('appointments')->where('id', $appointmentId)->first();

        if ($appointment === null) {
            throw new MedicalRefused('appointment_not_found', 404);
        }

        /** @var array<string, mixed> $row */
        $row = (array) $appointment;

        // The patient's own app is the second legitimate reader, and it asks the same
        // question as the clinic's: is this person on this visit?
        if (! app(ClinicalAccess::class)->mayRead((string) $row['provider_id'], $appointmentId, $actorId)) {
            throw new MedicalRefused('not_your_record', 403);
        }

        $chain = $this->chain((string) $row['provider_id'], (string) $row['id']);

        $this->logAccess(
            (string) $row['provider_id'],
            (string) $row['id'],
            $actorId,
            $this->roleFor($row, $actorId),
            (string) ($chain['current']['id'] ?? ''),
        );

        return $chain;
    }

    /**
     * The reading is recorded; the reading's content never is.
     */
    private function logAccess(string $providerId, string $appointmentId, string $actorId, string $role, ?string $medicalRecordId = null): void
    {
        DB::table('medical_record_access_log')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $providerId,
            'appointment_id' => $appointmentId,
            'medical_record_id' => $medicalRecordId,
            'actor_user_id' => $actorId,
            'actor_role' => $role,
            'occurred_at' => now(),
        ]);
    }

    /**
     * The role the read is recorded under: the visit's doctor, or the patient it
     * belongs to. The log holds no clinical content, only who read it and when.
     *
     * @param  array<string, mixed>  $appointment
     */
    private function roleFor(array $appointment, string $actorId): string
    {
        $author = DB::table('doctor_profiles')
            ->where('id', (string) $appointment['doctor_profile_id'])
            ->value('user_id');

        if ($author !== null && (string) $author === $actorId) {
            return 'doctor';
        }

        $patient = DB::table('patients')
            ->where('id', (string) $appointment['patient_id'])
            ->value('user_id');

        if ($patient !== null && (string) $patient === $actorId) {
            return 'patient';
        }

        // A colleague at the centre reads a note they did not write. The log is what
        // answers a complaint, and a doctor's read recorded as `staff` answers it
        // wrongly, so the role follows the account rather than the visit.
        if (DB::table('doctor_profiles')->where('user_id', $actorId)->exists()) {
            return 'doctor';
        }

        return 'staff';
    }

    /**
     * @param  array<string, mixed>  $appointment
     * @param  array{diagnosis?: string|null, notes?: string|null}  $attributes
     */
    private function insert(string $providerId, array $appointment, ?string $correctsRecordId, array $attributes): void
    {
        DB::table('medical_records')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $providerId,
            'appointment_id' => (string) $appointment['id'],
            'patient_id' => (string) $appointment['patient_id'],
            'doctor_profile_id' => (string) $appointment['doctor_profile_id'],
            'diagnosis' => $attributes['diagnosis'] ?? null,
            'notes' => $attributes['notes'] ?? null,
            'corrects_record_id' => $correctsRecordId,
            // Microseconds, so two rows written in the same second keep their order.
            'created_at' => now()->format('Y-m-d H:i:s.u'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function appointment(string $providerId, string $appointmentId): array
    {
        $appointment = DB::table('appointments')
            ->where('provider_id', $providerId)
            ->where('id', $appointmentId)
            ->first();

        if ($appointment === null) {
            throw new MedicalRefused('appointment_not_found', 404);
        }

        /** @var array<string, mixed> $row */
        $row = (array) $appointment;

        return $row;
    }

    /**
     * @param  array<string, mixed>  $appointment
     */
    private function assertAuthor(string $providerId, array $appointment, string $actorId): void
    {
        // Writing the note is the visit's doctor's, and only theirs. Asked of the one
        // policy, so a patient on the visit reads their record and writes none of it.
        if (! app(ClinicalAccess::class)->mayWrite($providerId, (string) $appointment['id'], $actorId)) {
            throw new MedicalRefused('not_the_appointment_doctor', 403);
        }
        // A visit that is over is a record, not a draft: nobody writes into a previous
        // visit, his own or a colleague's. A change to it is a correction that points at
        // what it corrects, and the old words stay exactly as they were.
        //
        // A visit that is over is the one that has ended: finished, missed, cancelled or
        // moved. One still ahead is not "previous" - the doctor may prepare its note - and
        // the visit in the clinic is the one he is writing now.
        if (in_array((string) ($appointment['status'] ?? ''), ['completed', 'no_show', 'cancelled_by_patient', 'cancelled_by_provider', 'rescheduled'], true)) {
            throw new MedicalRefused('visit_closed', 403);
        }

        // A visit that has not begun takes no clinical write at all (owner, 2026-12-30):
        // the note, the prescription and the files belong to a visit that is happening,
        // not to a booking that is still ahead. A note prepared in advance is a note
        // written on a visit that has not happened.
        if (CarbonImmutable::parse((string) ($appointment['starts_at'] ?? 'now'), 'UTC')->isFuture()) {
            throw new MedicalRefused('visit_not_started', 409);
        }
    }

    /**
     * The record and its corrections, oldest first, with the newest as `current`.
     *
     * @return array<string, mixed>
     */
    private function chain(string $providerId, string $appointmentId): array
    {
        $records = DB::table('medical_records')
            ->where('provider_id', $providerId)
            ->where('appointment_id', $appointmentId)
            // The original comes first, then the corrections in the order they were
            // written: the chain reads as the story of the note.
            ->orderByRaw('`corrects_record_id` is not null')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get()
            ->map(static function (object $record): array {
                /** @var array<string, mixed> $row */
                $row = (array) $record;

                return [
                    'id' => (string) $row['id'],
                    'appointment_id' => (string) $row['appointment_id'],
                    'patient_id' => (string) $row['patient_id'],
                    'doctor_profile_id' => (string) $row['doctor_profile_id'],
                    'diagnosis' => $row['diagnosis'],
                    'notes' => $row['notes'],
                    'corrects_record_id' => $row['corrects_record_id'],
                    'created_at' => $row['created_at'],
                ];
            })
            ->all();

        if ($records === []) {
            throw new MedicalRefused('medical_record_not_found', 404);
        }

        return [
            'appointment_id' => $appointmentId,
            'current' => $records[count($records) - 1],
            'records' => $records,
        ];
    }
}
