<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Every report is read for a closed date range, optionally narrowed to a branch or
 * a doctor. The range is required: an unbounded report over a clinic's whole life
 * is a slow query, not a feature.
 */
final class ReportRangeRequest extends FormRequest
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
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d'],
            'branch_id' => ['nullable', 'uuid'],
            'doctor_profile_id' => ['nullable', 'uuid'],
            'group_by' => ['nullable', Rule::in(['day', 'doctor', 'status'])],
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $from = (string) $this->input('from', '');
                $to = (string) $this->input('to', '');

                if ($from !== '' && $to !== '' && $to < $from) {
                    $validator->errors()->add('to', 'The end of the range cannot be before its start.');
                }
            },
        ];
    }

    /**
     * @return array{from: string, to: string, branch_id?: string|null, doctor_profile_id?: string|null, group_by?: string|null}
     */
    public function filters(): array
    {
        /** @var array{from: string, to: string, branch_id?: string|null, doctor_profile_id?: string|null, group_by?: string|null} $validated */
        $validated = $this->validated();

        return $validated;
    }
}
