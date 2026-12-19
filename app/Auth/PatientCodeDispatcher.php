<?php

declare(strict_types=1);

namespace App\Auth;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The code leaves the request after the answer has gone out.
 *
 * The provider takes seconds to accept a message, and a patient tapping "send me a
 * code" is waiting on a phone: the response has to be the row, not the provider's
 * round trip. So the attempt is deferred to the end of the request, and its outcome
 * is written to the row (`pending`, `sent`, `failed`) and to the log - a delivery that
 * fails after the response is a recorded fact, not a lost error.
 *
 * Nothing here needs a queue worker: the callback runs in the same process once the
 * response is on its way, which is what a deployment without a worker can offer.
 */
final class PatientCodeDispatcher
{
    public const REGISTRATION = 'patient_registration_intents';

    public const SIGN_IN = 'patient_login_codes';

    public function __construct(private readonly PatientCodeDelivery $delivery) {}

    /** Send after the response, and record what happened on the row. */
    public function afterResponse(string $table, string $id, string $phone, string $code): void
    {
        defer(function () use ($table, $id, $phone, $code): void {
            $this->deliverAndRecord($table, $id, $phone, $code);
        });
    }

    /**
     * The attempt itself: send, then write `sent` or `failed` on the row.
     *
     * @return string the status written
     */
    public function deliverAndRecord(string $table, string $id, string $phone, string $code): string
    {
        try {
            $status = $this->delivery->send($phone, $code) ? 'sent' : 'failed';
        } catch (Throwable $exception) {
            $status = 'failed';

            Log::warning('patient code delivery threw', [
                'phone' => $phone,
                'row' => $table.'#'.$id,
                'error' => $exception->getMessage(),
            ]);
        }

        DB::table($table)->where('id', $id)->update(['delivery_status' => $status]);

        if ($status === 'failed') {
            Log::warning('patient code delivery failed', ['phone' => $phone, 'row' => $table.'#'.$id]);
        }

        return $status;
    }
}
