<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Booking\AppointmentTransitions;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A staff transition. The action comes from the route, so it is checked against the
 * state machine here, together with the reason the transition requires.
 */
final class AppointmentTransitionRequest extends FormRequest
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
            'reason' => ['nullable', 'string'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $action = (string) $this->route('action');

                if (! AppointmentTransitions::exists($action)) {
                    $validator->errors()->add('action', 'Unknown appointment transition.');

                    return;
                }

                $reason = trim((string) $this->input('reason', ''));

                if (in_array($action, ['reject', 'no-show'], true) && mb_strlen($reason) < 3) {
                    $validator->errors()->add('reason', 'A reason is required for this transition.');
                }

                if (mb_strlen($reason) > 255) {
                    $validator->errors()->add('reason', 'The reason must be at most 255 characters.');
                }
            },
        ];
    }

    public function reason(): ?string
    {
        $reason = trim((string) $this->input('reason', ''));

        return $reason === '' ? null : $reason;
    }

    public function correlationId(): ?string
    {
        $key = (string) $this->header('Idempotency-Key');

        return $key === '' ? null : mb_substr($key, 0, 64);
    }
}
