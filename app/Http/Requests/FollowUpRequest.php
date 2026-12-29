<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The doctor's ask: a day, and at most a sentence saying why.
 *
 * The day is the whole request, so it is required and it is a date - a follow-up is
 * "come back on the twelfth", not a time. A day already behind us is not a follow-up
 * anybody can work, so it is refused here rather than reaching the queue and looking
 * like a call that is already late.
 */
final class FollowUpRequest extends FormRequest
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
            'due_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'due_on.after_or_equal' => (string) __('refusals.follow_up_day_in_the_past'),
        ];
    }
}
