<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Adding a member means adding an account that already exists: invitations to an
 * email address that has never signed up need a notification layer that is not
 * built yet, so the address must resolve to a user.
 */
final class AddProviderMemberRequest extends FormRequest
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
            'email' => ['required_without:user_id', 'nullable', 'string', 'email:rfc', 'max:254', 'exists:users,email'],
            'user_id' => ['required_without:email', 'nullable', 'uuid', 'exists:users,id'],
            'role' => ['required', Rule::in(['provider_supervisor', 'doctor', 'booking_employee'])],
            'capabilities' => ['sometimes', 'array'],
            'capabilities.*' => [Rule::in(['finance', 'collection', 'clinical', 'staff', 'reports', 'operations'])],
            'branch_id' => ['nullable', 'uuid'],
        ];
    }
}
