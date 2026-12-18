<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * A cancellation. The reason is mandatory: the service records it in the
 * append-only history next to who cancelled and when.
 */
final class CancelAppointmentRequest extends FormRequest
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
            'reason' => ['required', 'string', 'min:3', 'max:255'],
        ];
    }

    public function reason(): string
    {
        return (string) $this->string('reason');
    }

    public function correlationId(): ?string
    {
        $key = (string) $this->header('Idempotency-Key');

        return $key === '' ? null : mb_substr($key, 0, 64);
    }
}
