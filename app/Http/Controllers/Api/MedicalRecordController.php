<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\AnswersRefusals;
use App\Http\Controllers\Controller;
use App\Http\Requests\MedicalRecordRequest;
use App\Medical\MedicalRecords;
use App\Medical\MedicalRefused;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The clinical note of one visit.
 *
 * The provider routes sit behind `provider.access`; who may read or write is
 * decided inside the service from the appointment and the caller's grants, because
 * a doctor is the appointment's doctor and staff need the clinical capability.
 */
final class MedicalRecordController extends Controller
{
    use AnswersRefusals;

    public function __construct(private readonly MedicalRecords $records) {}

    public function store(MedicalRecordRequest $request, string $provider, string $appointment): JsonResponse
    {
        $actor = $this->user($request);

        return $this->attempt(fn (): JsonResponse => response()->json(
            $this->records->write($provider, $appointment, $actor, $this->attributes($request)),
            201
        ));
    }

    public function showForStaff(Request $request, string $provider, string $appointment): JsonResponse
    {
        $actor = $this->user($request);

        return $this->attempt(fn (): JsonResponse => response()->json(
            $this->records->forStaff($provider, $appointment, $actor)
        ));
    }

    public function correct(MedicalRecordRequest $request, string $provider, string $record): JsonResponse
    {
        $actor = $this->user($request);

        return $this->attempt(fn (): JsonResponse => response()->json(
            $this->records->correct($provider, $record, $actor, $this->attributes($request)),
            201
        ));
    }

    public function showForPatient(Request $request, string $appointment): JsonResponse
    {
        $actor = $this->user($request);

        return $this->attempt(fn (): JsonResponse => response()->json(
            $this->records->forPatient($appointment, $actor)
        ));
    }

    /**
     * @return array{diagnosis: string|null, notes: string|null}
     */
    private function attributes(MedicalRecordRequest $request): array
    {
        $diagnosis = $request->input('diagnosis');
        $notes = $request->input('notes');

        return [
            'diagnosis' => is_string($diagnosis) ? $diagnosis : null,
            'notes' => is_string($notes) ? $notes : null,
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
            return $this->refusal($refused);
        }
    }
}
