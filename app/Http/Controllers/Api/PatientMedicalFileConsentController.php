<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Medical\MedicalRefused;
use App\Medical\PatientMedicalFileConsents;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class PatientMedicalFileConsentController extends Controller
{
    public function __construct(private readonly PatientMedicalFileConsents $consents) {}

    public function index(Request $request): JsonResponse
    {
        $actor = $this->actor($request);
        $patientId = $this->patientId($actor);

        return $this->attempt(fn (): JsonResponse => response()->json([
            'data' => $this->consents->listForPatient($patientId, $actor),
        ]));
    }

    public function store(Request $request): JsonResponse
    {
        $actor = $this->actor($request);
        $data = $request->validate([
            'provider_id' => ['required', 'uuid'],
            'doctor_user_id' => ['required', 'uuid'],
            'purpose' => ['required', 'string', 'min:1', 'max:120'],
        ]);
        $patientId = $this->patientId($actor);

        return $this->attempt(fn (): JsonResponse => response()->json([
            'consent' => $this->consents->grant(
                $patientId,
                $actor,
                (string) $data['provider_id'],
                (string) $data['doctor_user_id'],
                trim((string) $data['purpose']),
            ),
        ], 201));
    }

    public function destroy(Request $request, string $consent): JsonResponse
    {
        $actor = $this->actor($request);
        $patientId = $this->patientId($actor);

        return $this->attempt(fn (): JsonResponse => response()->json(
            $this->consents->revoke($patientId, $actor, $consent)
        ));
    }

    private function actor(Request $request): string
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return (string) $user->id;
    }

    private function patientId(string $actor): string
    {
        $patientId = DB::table('patients')->where('user_id', $actor)->value('id');

        if (! is_string($patientId) || $patientId === '') {
            throw new MedicalRefused('patient_profile_not_found', 404);
        }

        return $patientId;
    }

    private function attempt(callable $work): JsonResponse
    {
        try {
            return $work();
        } catch (MedicalRefused $refused) {
            return response()->json(['reason' => $refused->reason], $refused->status);
        }
    }
}
