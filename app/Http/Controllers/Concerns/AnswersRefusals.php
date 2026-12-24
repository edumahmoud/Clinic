<?php

declare(strict_types=1);

namespace App\Http\Controllers\Concerns;

use Illuminate\Http\JsonResponse;

/**
 * The one way a refusal leaves the API.
 *
 * The reason code is what a client branches on; the sentence is what the person reads.
 * Ten controllers answered with the code alone, so a real refusal reached a screen as
 * `medical_record_not_found` - the same thing a broken button looks like. The sentence
 * comes from lang/{locale}/refusals.php, the catalogue every other refusal reads, and a
 * refusal that carries its own sentence (a staff refusal naming the person it is about)
 * keeps it. A code with no sentence in the catalogue still goes out as the code alone
 * rather than a wrong sentence, and RefusalSentencesTest fails the build before that can
 * happen.
 *
 * The argument is any refusal carrying a public `reason` and `status`: MedicalRefused,
 * ScheduleRefused and StaffRefused are three classes with one shape, and this is the one
 * place that turns any of them into a response.
 */
trait AnswersRefusals
{
    protected function refusal(object $refused): JsonResponse
    {
        /** @var string $reason */
        $reason = $refused->reason;
        /** @var int $status */
        $status = $refused->status;

        $body = ['reason' => $reason];

        $given = property_exists($refused, 'sentence') ? $refused->sentence : null;

        if (is_string($given) && $given !== '') {
            $body['message'] = $given;
        } else {
            $key = 'refusals.'.$reason;
            $sentence = __($key);

            if (is_string($sentence) && $sentence !== $key) {
                $body['message'] = $sentence;
            }
        }

        return response()->json($body, $status);
    }
}
