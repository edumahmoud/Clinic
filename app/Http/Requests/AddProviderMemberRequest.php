<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Adding a member: an address, a role, and - when the address has no account yet -
 * the name and the temporary password that create one.
 *
 * The email rule deliberately does not say whether the address has an account. An
 * address that exists is attached to the membership; an address that does not is
 * created with the password supplied. Both succeed, so this route no longer answers
 * "does this person have an account?" (P23-08).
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
            'email' => ['required_without:user_id', 'nullable', 'string', 'email:rfc', 'max:254'],
            'user_id' => ['required_without:email', 'nullable', 'uuid', 'exists:users,id'],
            // A new account needs both: a name to address the person by, and a
            // password that is temporary because the manager who typed it knows it.
            'name' => ['required_with:password', 'nullable', 'string', 'min:2', 'max:255'],
            'password' => ['required_with:name', 'nullable', 'string', Password::min(12)],
            // The number the member will confirm on their first sign-in. Optional: an
            // account hired with an address alone owes only the password.
            'phone' => ['nullable', 'string', 'regex:/^\+[1-9][0-9]{7,14}$/', 'unique:users,phone'],
            'role' => ['required', Rule::in(['provider_supervisor', 'doctor', 'booking_employee'])],
            'capabilities' => ['sometimes', 'array'],
            'capabilities.*' => [Rule::in(['finance', 'collection', 'clinical', 'staff', 'reports', 'operations'])],
            'branch_id' => ['nullable', 'uuid'],
        ];
    }
}
