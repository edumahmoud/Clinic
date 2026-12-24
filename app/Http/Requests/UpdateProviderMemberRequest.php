<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A patch carries the fields it changes: `role` replaces the member's role,
 * `capabilities` replaces the whole capability set (an empty array clears it).
 */
final class UpdateProviderMemberRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'role' => ['sometimes', Rule::in(['provider_supervisor', 'doctor', 'booking_employee', 'accountant'])],
            // The post, when the screen edits the job rather than the role: the desk and
            // the call centre share a role and are two jobs.
            'post' => ['sometimes', 'nullable', Rule::in(['supervisor', 'reception', 'call_center', 'doctor', 'accountant'])],
            'capabilities' => ['sometimes', 'array'],
            'capabilities.*' => [Rule::in(['finance', 'collection', 'clinical', 'staff', 'reports', 'operations', 'booking', 'calls'])],
            'name' => ['sometimes', 'string', 'min:2', 'max:255'],
            // The number the employee signs in with, in the same shape the add path
            // takes it. Whether another account already holds it is the service's
            // question, because that refusal has to be a sentence, not a field error.
            'phone' => ['sometimes', 'string', 'regex:/^\+[1-9][0-9]{7,14}$/'],
            'email' => ['sometimes', 'string', 'email:rfc', 'max:254'],
            'license' => ['sometimes', 'nullable', 'string', 'digits_between:4,60'],
            // The clinic's own speciality list; null files the doctor under none.
            'specialty_id' => ['sometimes', 'nullable', 'uuid', 'exists:specialties,id'],
        ];
    }
}
