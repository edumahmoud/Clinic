<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

/**
 * An advisory availability window for a public offering.
 *
 * Advisory only: the booking itself revalidates the slot under a lock, so a stale
 * answer here can never produce a double booking.
 */
final class MarketplaceAvailabilityRequest extends FormRequest
{
    private const MAX_DAYS = 62;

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
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            // The branch the patient is looking at, when the screen has one: the
            // doctor's other branches are not this page's answer.
            'branch' => ['nullable', 'uuid'],
        ];
    }

    /** The branch the caller came from, or null when the screen has none. */
    public function branch(): ?string
    {
        $branch = $this->query('branch');

        return is_string($branch) && $branch !== '' ? $branch : null;
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $from = CarbonImmutable::createFromFormat('Y-m-d', (string) $this->string('from'));
                $to = CarbonImmutable::createFromFormat('Y-m-d', (string) $this->string('to'));

                if ($from === null || $to === null) {
                    return;
                }

                if ($from->diffInDays($to) > self::MAX_DAYS) {
                    $validator->errors()->add('to', 'Ask for at most '.self::MAX_DAYS.' days at a time.');
                }
            },
        ];
    }

    public function from(): string
    {
        return (string) $this->string('from');
    }

    public function to(): string
    {
        return (string) $this->string('to');
    }
}
