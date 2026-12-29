<?php

declare(strict_types=1);

namespace App\Medical;

use App\Authorization\ClinicalAccess;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The prescription a visit produces, and its amendments.
 *
 * Written once by the visit's own doctor and corrected by appending a new script that
 * points at the one it replaces - the original is never edited, for the same reason the
 * clinical note is not. Read by the visit's doctor and by its patient.
 */
final class Prescriptions
{
    /**
     * @param  array{instructions?: string|null, lines: array<int, array<string, mixed>>}  $attributes
     * @return array<string, mixed>
     */
    public function write(string $providerId, string $appointmentId, string $actorId, array $attributes): array
    {
        $appointment = $this->appointment($providerId, $appointmentId);

        $this->assertAuthor($providerId, $appointment, $actorId);

        // One script per visit. A second is a mistake, not an amendment: the amendment
        // has its own route and points at the script it replaces.
        $exists = DB::table('prescriptions')
            ->where('provider_id', $providerId)
            ->where('appointment_id', $appointmentId)
            ->whereNull('corrects_prescription_id')
            ->exists();

        if ($exists) {
            throw new MedicalRefused('prescription_exists', 409);
        }

        $id = $this->insert($providerId, $appointment, null, $actorId, $attributes);

        return $this->one($providerId, $id, $actorId);
    }

    /**
     * @param  array{instructions?: string|null, lines: array<int, array<string, mixed>>}  $attributes
     * @return array<string, mixed>
     */
    public function correct(string $providerId, string $prescriptionId, string $actorId, array $attributes): array
    {
        $original = DB::table('prescriptions')
            ->where('provider_id', $providerId)
            ->where('id', $prescriptionId)
            ->first();

        if ($original === null) {
            throw new MedicalRefused('prescription_not_found', 404);
        }

        /** @var array<string, mixed> $row */
        $row = (array) $original;

        $appointment = $this->appointment($providerId, (string) $row['appointment_id']);

        $this->assertAuthor($providerId, $appointment, $actorId);

        $id = $this->insert($providerId, $appointment, $prescriptionId, $actorId, $attributes);

        return $this->one($providerId, $id, $actorId);
    }

    /**
     * The same sheet, written again while the visit is still open.
     *
     * Saving is the signature, and the visit is not over: the doctor reads back what he
     * saved, fixes a dose, drops a line, and saves again. It stays one sheet - same row,
     * same id - and the signature moves to the moment he last saved, because that is the
     * words he now stands behind. `assertAuthor` is what ends it: a visit that has ended
     * is a record, and there a change is a correction that points at what it corrects.
     *
     * @param  array{instructions?: string|null, lines: array<int, array<string, mixed>>}  $attributes
     * @return array<string, mixed>
     */
    public function rewrite(string $providerId, string $prescriptionId, string $actorId, array $attributes): array
    {
        $script = DB::table('prescriptions')
            ->where('provider_id', $providerId)
            ->where('id', $prescriptionId)
            ->first();

        if ($script === null) {
            throw new MedicalRefused('prescription_not_found', 404);
        }

        /** @var array<string, mixed> $row */
        $row = (array) $script;

        $appointment = $this->appointment($providerId, (string) $row['appointment_id']);

        $this->assertAuthor($providerId, $appointment, $actorId);

        DB::transaction(function () use ($providerId, $prescriptionId, $actorId, $attributes): void {
            $now = now();

            DB::table('prescriptions')
                ->where('provider_id', $providerId)
                ->where('id', $prescriptionId)
                ->update([
                    'instructions' => $this->text($attributes['instructions'] ?? null, 2000),
                    'approved_at' => $now,
                    'approved_by_user_id' => $actorId,
                    'updated_at' => $now,
                ]);

            DB::table('prescription_lines')->where('prescription_id', $prescriptionId)->delete();

            $this->lines($prescriptionId, $attributes, $now);
        });

        return $this->one($providerId, $prescriptionId, $actorId);
    }

    /**
     * The signature on a script that was written before saving was the signature.
     *
     * Approval now happens in `insert()`: the doctor who saves the sheet signs it, and a
     * correction is a new sheet he signs by saving it too. So there is nothing left for
     * this route to do on a signed script, and it must not move a signature that exists -
     * that would turn a second act into a later opinion. It stays for the rows written
     * before the change, which carry no approval at all, and it stamps only those.
     *
     * @return array<string, mixed>
     */
    public function approve(string $providerId, string $prescriptionId, string $actorId): array
    {
        $script = DB::table('prescriptions')
            ->where('provider_id', $providerId)
            ->where('id', $prescriptionId)
            ->first();

        if ($script === null) {
            throw new MedicalRefused('prescription_not_found', 404);
        }

        /** @var array<string, mixed> $row */
        $row = (array) $script;

        $appointment = $this->appointment($providerId, (string) $row['appointment_id']);

        $this->assertAuthor($providerId, $appointment, $actorId);

        if ($row['approved_at'] === null) {
            $now = now();

            DB::table('prescriptions')
                ->where('provider_id', $providerId)
                ->where('id', $prescriptionId)
                ->update([
                    'approved_at' => $now,
                    'approved_by_user_id' => $actorId,
                    'updated_at' => $now,
                ]);
        }

        return $this->one($providerId, $prescriptionId, $actorId);
    }

    /** @return array<string, mixed> */
    public function chain(string $providerId, string $appointmentId, string $actorId): array
    {
        $this->appointment($providerId, $appointmentId);

        if (! app(ClinicalAccess::class)->mayRead($providerId, $appointmentId, $actorId)) {
            throw new MedicalRefused('clinical_access_refused', 403);
        }

        $scripts = DB::table('prescriptions')
            ->where('provider_id', $providerId)
            ->where('appointment_id', $appointmentId)
            // The original first, then the amendments in the order they were written:
            // the chain reads as the story of the script.
            ->orderByRaw('`corrects_prescription_id` is not null')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get()
            ->map(fn (object $script): array => $this->present($providerId, (array) $script))
            ->all();

        if ($scripts === []) {
            throw new MedicalRefused('prescription_not_found', 404);
        }

        return [
            'appointment_id' => $appointmentId,
            'current' => $scripts[count($scripts) - 1],
            'prescriptions' => $scripts,
        ];
    }

    /** @return array<string, mixed> */
    public function forPatient(string $appointmentId, string $actorId): array
    {
        $appointment = DB::table('appointments')->where('id', $appointmentId)->first();

        if ($appointment === null) {
            throw new MedicalRefused('appointment_not_found', 404);
        }

        /** @var array<string, mixed> $row */
        $row = (array) $appointment;

        if (! app(ClinicalAccess::class)->mayRead((string) $row['provider_id'], $appointmentId, $actorId)) {
            throw new MedicalRefused('not_your_record', 403);
        }

        return $this->chain((string) $row['provider_id'], $appointmentId, $actorId);
    }

    /** @return array<string, mixed> */
    public function one(string $providerId, string $prescriptionId, string $actorId): array
    {
        $script = DB::table('prescriptions')
            ->where('provider_id', $providerId)
            ->where('id', $prescriptionId)
            ->first();

        if ($script === null) {
            throw new MedicalRefused('prescription_not_found', 404);
        }

        /** @var array<string, mixed> $row */
        $row = (array) $script;

        if (! app(ClinicalAccess::class)->mayRead($providerId, (string) $row['appointment_id'], $actorId)) {
            throw new MedicalRefused('clinical_access_refused', 403);
        }

        return $this->present($providerId, $row);
    }

    /**
     * @param  array<string, mixed>  $appointment
     * @param  array{instructions?: string|null, lines: array<int, array<string, mixed>>}  $attributes
     */
    private function insert(string $providerId, array $appointment, ?string $corrects, string $actorId, array $attributes): string
    {
        return DB::transaction(function () use ($providerId, $appointment, $corrects, $actorId, $attributes): string {
            $id = (string) Str::uuid();
            $now = now();

            DB::table('prescriptions')->insert([
                'id' => $id,
                'provider_id' => $providerId,
                'appointment_id' => (string) $appointment['id'],
                'patient_id' => (string) $appointment['patient_id'],
                'doctor_profile_id' => (string) $appointment['doctor_profile_id'],
                'instructions' => $this->text($attributes['instructions'] ?? null, 2000),
                'corrects_prescription_id' => $corrects,
                // Saving the script is the approval. The doctor who writes it is the one
                // who stands behind it, and the moment it is saved is the moment it is
                // signed - there is no separate act to forget, or to repeat, or to read
                // as a different opinion from the words on the sheet.
                'approved_at' => $now,
                'approved_by_user_id' => $actorId,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $this->lines($id, $attributes, $now);

            return $id;
        });
    }

    /**
     * The lines of a sheet, in the doctor's own order, kept exactly as he wrote them.
     *
     * @param  array{instructions?: string|null, lines: array<int, array<string, mixed>>}  $attributes
     */
    private function lines(string $prescriptionId, array $attributes, CarbonInterface $now): void
    {
        $position = 1;

        foreach ($attributes['lines'] as $line) {
            DB::table('prescription_lines')->insert([
                'id' => (string) Str::uuid(),
                'prescription_id' => $prescriptionId,
                'position' => $position++,
                'drug_name' => (string) ($line['drug_name'] ?? ''),
                'dose' => $this->text($line['dose'] ?? null, 120),
                'frequency' => $this->text($line['frequency'] ?? null, 120),
                'duration' => $this->text($line['duration'] ?? null, 120),
                'quantity' => $this->text($line['quantity'] ?? null, 120),
                'route' => $this->text($line['route'] ?? null, 60),
                'instructions' => $this->text($line['instructions'] ?? null, 255),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    /** @return array<string, mixed> */
    private function appointment(string $providerId, string $appointmentId): array
    {
        $appointment = DB::table('appointments')
            ->where('provider_id', $providerId)
            ->where('id', $appointmentId)
            ->first();

        if ($appointment === null) {
            throw new MedicalRefused('appointment_not_found', 404);
        }

        return (array) $appointment;
    }

    /**
     * @param  array<string, mixed>  $appointment
     */
    private function assertAuthor(string $providerId, array $appointment, string $actorId): void
    {
        // Writing the script is the visit's doctor's, and only theirs: asked of the one
        // policy, so a patient reads their prescriptions and writes none of them.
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
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function present(string $providerId, array $row): array
    {
        $lines = DB::table('prescription_lines')
            ->where('prescription_id', (string) $row['id'])
            ->orderBy('position')
            ->get()
            ->map(static function (object $line): array {
                /** @var array<string, mixed> $one */
                $one = (array) $line;

                return [
                    'position' => (int) $one['position'],
                    'drug_name' => (string) $one['drug_name'],
                    'dose' => $one['dose'],
                    'frequency' => $one['frequency'],
                    'duration' => $one['duration'],
                    'quantity' => $one['quantity'],
                    'route' => $one['route'],
                    'instructions' => $one['instructions'],
                ];
            })
            ->all();

        $doctorName = DB::table('doctor_profiles as d')
            ->join('users as u', 'u.id', '=', 'd.user_id')
            ->where('d.id', (string) $row['doctor_profile_id'])
            ->value('u.name');

        return [
            'id' => (string) $row['id'],
            'provider_id' => $providerId,
            'appointment_id' => (string) $row['appointment_id'],
            'patient_id' => (string) $row['patient_id'],
            'doctor_profile_id' => (string) $row['doctor_profile_id'],
            'doctor_name' => is_string($doctorName) ? $doctorName : null,
            'instructions' => $row['instructions'],
            'corrects_prescription_id' => $row['corrects_prescription_id'],
            // Who signed it, and when: the doctor and the moment it was saved.
            'approved_at' => $row['approved_at'],
            'approved_by_user_id' => $row['approved_by_user_id'],
            'created_at' => $row['created_at'],
            'lines' => $lines,
        ];
    }

    private function text(mixed $value, int $max): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : mb_substr($trimmed, 0, $max);
    }
}
