<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A booking request. The tenant is resolved from the slot, and the caller's right
 * to act for that patient is checked in the controller before the service runs.
 */
final class CreateAppointmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'slot_id' => ['required', 'uuid', 'exists:appointment_slots,id'],
            'patient_id' => ['required', 'uuid', 'exists:patients,id'],
            // A desk booking made as a session of a treatment plan names the item it
            // belongs to. Optional, because every other booking is an ordinary visit.
            'plan_item_id' => ['nullable', 'uuid', 'exists:treatment_plan_items,id'],
            // What the visit is: an ordinary visit, or the follow-up the doctor asked for.
            // A follow-up is a visit, never a catalogue service, and its price starts
            // empty so the desk writes it when the patient attends.
            'kind' => ['nullable', 'in:visit,followup'],
        ];
    }

    /**
     * The idempotency key is a header, not a body field, so it is checked here.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $key = (string) $this->header('Idempotency-Key');

                if ($key === '' || mb_strlen($key) > 255) {
                    $validator->errors()->add(
                        'idempotency_key',
                        'An Idempotency-Key header between 1 and 255 characters is required.',
                    );
                }
            },
        ];
    }

    public function idempotencyKey(): string
    {
        return (string) $this->header('Idempotency-Key');
    }
}
