<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Booking\FollowUps;
use App\Http\Controllers\Concerns\AnswersRefusals;
use App\Http\Controllers\Controller;
use App\Http\Requests\FollowUpRequest;
use App\Medical\MedicalRefused;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The doctor's follow-up day, and the queue the centre works it from.
 *
 * The doctor writes the day inside his visit; the queue, the call and the booking are
 * the desk's - so the write is the visit's own doctor's, and the queue is the calls
 * capability's, which is the same grant that already answers the patients waiting on
 * the phone.
 */
final class ProviderFollowUpController extends Controller
{
    use AnswersRefusals;

    public function __construct(private readonly FollowUps $followUps) {}

    public function index(Request $request, string $provider): JsonResponse
    {
        $state = $request->query('state');
        $branch = $request->query('branch_id');

        return response()->json([
            'data' => $this->followUps->queue(
                $provider,
                is_string($state) && $state !== '' ? $state : null,
                is_string($branch) && $branch !== '' ? $branch : null,
                // Whose screen this is: the row says whether this reader holds it.
                $this->user($request),
            ),
        ]);
    }

    public function show(Request $request, string $provider, string $appointment): JsonResponse
    {
        return $this->attempt(fn (): JsonResponse => response()->json([
            'data' => $this->followUps->forVisit($provider, $appointment, $this->user($request)),
        ]));
    }

    /**
     * One patient's follow-ups, as the record shows them: every state, newest day first,
     * with the visit each one became when it has one.
     */
    public function forPatient(Request $request, string $provider, string $patient): JsonResponse
    {
        return response()->json([
            'data' => $this->followUps->forPatient($provider, $patient, $this->user($request)),
        ]);
    }

    public function store(FollowUpRequest $request, string $provider, string $appointment): JsonResponse
    {
        $note = $request->input('note');

        return $this->attempt(fn (): JsonResponse => response()->json(
            $this->followUps->request(
                $provider,
                $appointment,
                (string) $request->input('due_on'),
                is_string($note) && trim($note) !== '' ? mb_substr(trim($note), 0, 500) : null,
                $this->user($request),
            ),
            201,
        ));
    }

    /**
     * Taking the row, and giving it back.
     *
     * The queue is the `calls` grant's, and so is taking from it: an employee who may
     * work the list may take a row, and the row is his until he gives it back.
     */
    public function claim(Request $request, string $provider, string $followUp): JsonResponse
    {
        return $this->attempt(fn (): JsonResponse => response()->json(
            $this->followUps->claim($provider, $followUp, $this->user($request)),
        ));
    }

    public function releaseClaim(Request $request, string $provider, string $followUp): JsonResponse
    {
        return $this->attempt(fn (): JsonResponse => response()->json(
            $this->followUps->release($provider, $followUp, $this->user($request)),
        ));
    }

    public function cancelled(Request $request, string $provider, string $followUp): JsonResponse
    {
        // «تمام الالغاء بسبب»: a cancellation without a reason is a row nobody can
        // explain later, so the reason is required and it is kept on the row.
        $reason = $request->input('reason');

        if (! is_string($reason) || trim($reason) === '') {
            return $this->refusal(new MedicalRefused('follow_up_cancel_reason_required', 422));
        }

        return $this->attempt(fn (): JsonResponse => response()->json(
            $this->followUps->cancel($provider, $followUp, $reason, $this->user($request)),
        ));
    }

    public function booked(Request $request, string $provider, string $followUp): JsonResponse
    {
        $appointment = $request->input('appointment_id');

        if (! is_string($appointment) || $appointment === '') {
            return response()->json(['reason' => 'appointment_required'], 422);
        }

        return $this->attempt(fn (): JsonResponse => response()->json(
            $this->followUps->book($provider, $followUp, $appointment, $this->user($request)),
        ));
    }

    /** The one refusal shape: the service's own codes, with the sentences they carry. */
    private function attempt(callable $act): JsonResponse
    {
        try {
            return $act();
        } catch (MedicalRefused $refused) {
            return $this->refusal($refused);
        }
    }

    private function user(Request $request): string
    {
        return (string) $request->user()?->getAuthIdentifier();
    }
}
