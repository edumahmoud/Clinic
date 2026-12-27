<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Where a member works. An empty list is the whole centre, which is what a hire
 * has always meant; a list names the branches and nothing else.
 */
final class UpdateMemberBranchesRequest extends FormRequest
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
            'branch_ids' => ['present', 'array', 'max:100'],
            'branch_ids.*' => ['uuid'],
        ];
    }
}
