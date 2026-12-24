<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * A prescription carries the lines the doctor wrote, in the order they wrote them.
 *
 * A script with no line is not a prescription, so at least one is required; the fields
 * inside a line are the doctor's shorthand and stay free text rather than a coded
 * vocabulary the product has not agreed.
 */
final class PrescriptionRequest extends FormRequest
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
            'instructions' => ['nullable', 'string', 'max:2000'],
            'lines' => ['required', 'array', 'min:1', 'max:50'],
            'lines.*.drug_name' => ['required', 'string', 'max:200'],
            'lines.*.dose' => ['nullable', 'string', 'max:120'],
            'lines.*.frequency' => ['nullable', 'string', 'max:120'],
            'lines.*.duration' => ['nullable', 'string', 'max:120'],
            'lines.*.quantity' => ['nullable', 'string', 'max:120'],
            'lines.*.route' => ['nullable', 'string', 'max:60'],
            'lines.*.instructions' => ['nullable', 'string', 'max:255'],
        ];
    }
}
