<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\PrescriptionRequest;
use App\Medical\MedicalRefused;
use App\Medical\Prescriptions;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The prescription of one visit.
 *
 * Who may write and who may read is decided inside the service, from the appointment
 * and the caller's relationship to it: the visit's own doctor writes, and the visit's
 * doctor or its patient reads. No capability grants either.
 */
final class PrescriptionController extends Controller
{
    public function __construct(private readonly Prescriptions $prescriptions) {}

    public function store(PrescriptionRequest $request, string $provider, string $appointment): JsonResponse
    {
        $actor = $this->user($request);

        return $this->attempt(fn (): JsonResponse => response()->json(
            $this->prescriptions->write($provider, $appointment, $actor, $this->attributes($request)),
            201
        ));
    }

    public function index(Request $request, string $provider, string $appointment): JsonResponse
    {
        $actor = $this->user($request);

        return $this->attempt(fn (): JsonResponse => response()->json(
            $this->prescriptions->chain($provider, $appointment, $actor)
        ));
    }

    public function correct(PrescriptionRequest $request, string $provider, string $prescription): JsonResponse
    {
        $actor = $this->user($request);

        return $this->attempt(fn (): JsonResponse => response()->json(
            $this->prescriptions->correct($provider, $prescription, $actor, $this->attributes($request)),
            201
        ));
    }

    public function show(Request $request, string $provider, string $prescription): JsonResponse
    {
        $actor = $this->user($request);

        return $this->attempt(fn (): JsonResponse => response()->json([
            'prescription' => $this->prescriptions->one($provider, $prescription, $actor),
        ]));
    }

    public function forPatient(Request $request, string $appointment): JsonResponse
    {
        $actor = $this->user($request);

        return $this->attempt(fn (): JsonResponse => response()->json(
            $this->prescriptions->forPatient($appointment, $actor)
        ));
    }

    /**
     * @return array{instructions: string|null, lines: array<int, array<string, mixed>>}
     */
    private function attributes(PrescriptionRequest $request): array
    {
        /** @var array<int, array<string, mixed>> $lines */
        $lines = array_values(array_filter(
            (array) $request->input('lines', []),
            static fn ($line): bool => is_array($line),
        ));

        $instructions = $request->input('instructions');

        return [
            'instructions' => is_string($instructions) ? $instructions : null,
            'lines' => $lines,
        ];
    }

    private function user(Request $request): string
    {
        $user = $request->user();

        abort_unless($user instanceof User, 401);

        return $user->id;
    }

    private function attempt(callable $work): JsonResponse
    {
        try {
            return $work();
        } catch (MedicalRefused $refused) {
            // The code is what the client branches on; the sentence is what the doctor
            // reads, and it comes from the same catalogue every other refusal uses.
            $body = ['reason' => $refused->reason];
            $key = 'refusals.'.$refused->reason;
            $sentence = __($key);

            if ($sentence !== $key) {
                $body['message'] = $sentence;
            }

            return response()->json($body, $refused->status);
        }
    }
}
