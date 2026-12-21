<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * `provider_type` stays a free string of at most 20 characters: the data
 * dictionary defines no closed set for it and the schema carries no CHECK, so
 * inventing one here would be a policy nobody approved (Q-01).
 */
final class RegisterProviderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * The schema stores both codes in upper case, and its CHECK constraints reject
     * anything else, so a lower-case input is normalised here rather than failing
     * as a database error.
     */
    protected function prepareForValidation(): void
    {
        foreach (['country_code', 'default_currency'] as $field) {
            $value = $this->input($field);

            if (is_string($value)) {
                $this->merge([$field => strtoupper($value)]);
            }
        }
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'provider_type' => ['required', 'string', 'max:20'],
            'legal_name' => ['required', 'string', 'max:255'],
            'display_name' => ['required', 'string', 'max:255'],
            'name_ar' => ['sometimes', 'nullable', 'string', 'max:255'],
            'name_en' => ['sometimes', 'nullable', 'string', 'max:255'],
            // One line under the name: long enough for a sentence, short enough that it
            // never wraps in the header it is drawn in.
            'slogan' => ['sometimes', 'nullable', 'string', 'max:160'],
            'brand_color' => ['sometimes', 'nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'country_code' => ['sometimes', 'string', 'size:2'],
            'default_currency' => ['sometimes', 'string', 'size:3'],
        ];
    }
}
