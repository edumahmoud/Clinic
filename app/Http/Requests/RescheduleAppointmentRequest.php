<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * A move to another slot. The service decides whether the target is bookable.
 */
final class RescheduleAppointmentRequest extends FormRequest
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
            'slot_id' => ['required', 'uuid', 'exists:appointment_slots,id'],
        ];
    }

    public function slotId(): string
    {
        return (string) $this->string('slot_id');
    }

    public function correlationId(): ?string
    {
        $key = (string) $this->header('Idempotency-Key');

        return $key === '' ? null : mb_substr($key, 0, 64);
    }
}
