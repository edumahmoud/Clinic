<?php

declare(strict_types=1);

namespace App\Medical;

use App\Authorization\ProviderAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The orders a visit leaves behind: a lab test, an image, a procedure.
 *
 * The appointment is the anchor. An order is written by the visit's own doctor or by
 * staff holding the clinical capability, and a patient reads only the orders on their
 * own visit that the clinic marked visible — the default, because an order the patient
 * cannot see is an order they cannot follow.
 */
final class MedicalOrders
{
    private const TYPES = ['lab', 'imaging', 'procedure'];

    /**
     * @param  array{type: string, title: string, notes?: string|null, visible_to_patient?: bool|null}  $attributes
     * @return array<string, mixed>
     */
    public function create(string $providerId, string $appointmentId, string $actorId, array $attributes): array
    {
        $appointment = $this->appointment($providerId, $appointmentId);

        $this->assertMayOrder($providerId, $appointmentId, $actorId);

        $type = $attributes['type'];

        if (! in_array($type, self::TYPES, true)) {
            throw new MedicalRefused('order_type_invalid', 422);
        }

        $title = trim($attributes['title']);

        if ($title === '') {
            throw new MedicalRefused('order_title_required', 422);
        }

        $id = (string) Str::uuid();
        $now = now();

        DB::table('medical_orders')->insert([
            'id' => $id,
            'provider_id' => $providerId,
            'appointment_id' => $appointmentId,
            'patient_id' => (string) $appointment['patient_id'],
            'ordered_by_user_id' => $actorId,
            'type' => $type,
            'title' => $title,
            'notes' => $this->notes($attributes['notes'] ?? null),
            'status' => 'requested',
            'visible_to_patient' => $attributes['visible_to_patient'] ?? true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return $this->present($this->row($providerId, $id));
    }

    private function notes(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function forAppointment(string $providerId, string $appointmentId, string $actorId): array
    {
        $this->appointment($providerId, $appointmentId);

        if (! $this->mayRead($providerId, $appointmentId, $actorId)) {
            throw new MedicalRefused('not_your_record', 403);
        }

        return $this->list($providerId, $appointmentId, false);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function forPatient(string $appointmentId, string $actorId): array
    {
        $appointment = DB::table('appointments')->where('id', $appointmentId)->first();

        if ($appointment === null) {
            throw new MedicalRefused('appointment_not_found', 404);
        }

        /** @var array<string, mixed> $row */
        $row = (array) $appointment;
        $owner = DB::table('patients')->where('id', (string) $row['patient_id'])->value('user_id');

        if ($owner === null || (string) $owner !== $actorId) {
            throw new MedicalRefused('not_your_record', 403);
        }

        return $this->list((string) $row['provider_id'], $appointmentId, true);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function list(string $providerId, string $appointmentId, bool $onlyVisible): array
    {
        return DB::table('medical_orders')
            ->where('provider_id', $providerId)
            ->where('appointment_id', $appointmentId)
            ->when($onlyVisible, static fn ($query) => $query->where('visible_to_patient', true))
            ->orderBy('created_at')
            ->get()
            ->map(fn (object $row): array => $this->present((array) $row))
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function row(string $providerId, string $id): array
    {
        $row = DB::table('medical_orders')
            ->where('provider_id', $providerId)
            ->where('id', $id)
            ->first();

        if ($row === null) {
            throw new MedicalRefused('order_not_found', 404);
        }

        return (array) $row;
    }

    /**
     * @return array<string, mixed>
     */
    private function appointment(string $providerId, string $appointmentId): array
    {
        $row = DB::table('appointments')
            ->where('provider_id', $providerId)
            ->where('id', $appointmentId)
            ->first();

        if ($row === null) {
            throw new MedicalRefused('appointment_not_found', 404);
        }

        return (array) $row;
    }

    private function assertMayOrder(string $providerId, string $appointmentId, string $actorId): void
    {
        if (! $this->mayRead($providerId, $appointmentId, $actorId)) {
            throw new MedicalRefused('not_your_record', 403);
        }
    }

    /**
     * The visit's own doctor, or a member holding the clinical capability.
     */
    private function mayRead(string $providerId, string $appointmentId, string $actorId): bool
    {
        $doctorUserId = DB::table('appointments as a')
            ->join('doctor_profiles as d', 'd.id', '=', 'a.doctor_profile_id')
            ->where('a.provider_id', $providerId)
            ->where('a.id', $appointmentId)
            ->value('d.user_id');

        if ($doctorUserId !== null && (string) $doctorUserId === $actorId) {
            return true;
        }

        return (new ProviderAccess($actorId))->hasCapability($providerId, 'clinical');
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function present(array $row): array
    {
        return [
            'id' => (string) $row['id'],
            'appointment_id' => (string) $row['appointment_id'],
            'type' => (string) $row['type'],
            'title' => (string) $row['title'],
            'notes' => $row['notes'] === null ? null : (string) $row['notes'],
            'status' => (string) $row['status'],
            'visible_to_patient' => (bool) $row['visible_to_patient'],
            'ordered_by' => $this->orderedBy((string) ($row['ordered_by_user_id'] ?? '')),
            'created_at' => (string) $row['created_at'],
            'completed_at' => $row['completed_at'] === null ? null : (string) $row['completed_at'],
        ];
    }

    private function orderedBy(string $userId): ?string
    {
        if ($userId === '') {
            return null;
        }

        $name = DB::table('users')->where('id', $userId)->value('name');

        return $name === null ? null : (string) $name;
    }
}
