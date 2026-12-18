<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A cash payment or a refund recorded by staff.
 *
 * The amount is integer minor units (piastres): money never travels as a float. The
 * idempotency key is a header, and a repeated key is answered with the first
 * outcome rather than a second ledger entry.
 */
final class RecordPaymentRequest extends FormRequest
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
            'amount_minor' => ['required', 'integer', 'min:1'],
            'method' => ['required', 'string', 'in:cash,card,transfer'],
            'reason' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $key = (string) $this->header('Idempotency-Key');

                if ($key === '' || mb_strlen($key) > 255) {
                    $validator->errors()->add(
                        'idempotency_key',
                        'An Idempotency-Key header between 1 and 255 characters is required.',
                    );
                }
            },
        ];
    }

    public function amountMinor(): int
    {
        return (int) $this->input('amount_minor');
    }

    public function method(): string
    {
        return (string) $this->string('method');
    }

    public function reason(): ?string
    {
        $reason = trim((string) $this->input('reason', ''));

        return $reason === '' ? null : $reason;
    }

    public function idempotencyKey(): string
    {
        return (string) $this->header('Idempotency-Key');
    }
}
