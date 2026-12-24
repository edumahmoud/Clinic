<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A record needs a diagnosis, notes, or both: a row with neither says nothing
 * about the visit and only looks like documentation.
 */
final class MedicalRecordRequest extends FormRequest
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
            'diagnosis' => ['nullable', 'string', 'max:5000'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $diagnosis = trim((string) $this->input('diagnosis', ''));
                $notes = trim((string) $this->input('notes', ''));

                if ($diagnosis === '' && $notes === '') {
                    // The one message in this flow a person reads, so it comes from the
                    // same catalogue every other refusal uses - not a hardcoded English
                    // string in a screen his doctors work in Arabic.
                    $validator->errors()->add('diagnosis', (string) __('refusals.medical_record_needs_content'));
                }
            },
        ];
    }
}
