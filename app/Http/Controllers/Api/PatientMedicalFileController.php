<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\AnswersRefusals;
use App\Http\Controllers\Controller;
use App\Medical\MedicalRefused;
use App\Medical\PatientMedicalFile;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class PatientMedicalFileController extends Controller
{
    use AnswersRefusals;

    private readonly PatientMedicalFile $files;

    public function __construct(PatientMedicalFile $files)
    {
        $this->files = $files;
    }

    public function showForProvider(Request $request, string $provider, string $patient): JsonResponse
    {
        $actor = $this->actor($request);

        // No purpose, no consent: a doctor of this centre reads this centre's patient.
        // The product has no doctor outside a centre, so there is nobody the consent was
        // for. The consent machinery stays in the API for the routes that still name it.
        return $this->attempt(fn (): JsonResponse => response()->json(
            $this->files->show($provider, $patient, $actor)
        ));
    }

    public function showForPatient(Request $request): JsonResponse
    {
        $actor = $this->actor($request);

        return $this->attempt(fn (): JsonResponse => response()->json(
            $this->files->showForOwner($actor)
        ));
    }

    public function updateForPatient(Request $request): JsonResponse
    {
        $actor = $this->actor($request);
        $data = $request->validate([
            'blood_group' => ['nullable', 'in:A+,A-,B+,B-,AB+,AB-,O+,O-'],
            'chronic_conditions' => ['sometimes', 'array', 'max:100'],
            'chronic_conditions.*' => ['string', 'max:255'],
            'allergies' => ['sometimes', 'array', 'max:100'],
            'allergies.*' => ['string', 'max:255'],
            'current_medications' => ['sometimes', 'array', 'max:100'],
            'current_medications.*' => ['string', 'max:255'],
            'emergency_contact_name' => ['nullable', 'string', 'max:160'],
            'emergency_contact_phone' => ['nullable', 'string', 'max:20'],
            'emergency_contact_relationship' => ['nullable', 'string', 'max:80'],
        ]);

        return $this->attempt(function () use ($actor, $data): JsonResponse {
            $patientId = (string) DB::table('patients')
                ->where('user_id', $actor)->value('id');
            if ($patientId === '') {
                return response()->json(['reason' => 'patient_profile_not_found'], 404);
            }

            return response()->json($this->files->updateProfile($patientId, $actor, $data));
        });
    }

    private function actor(Request $request): string
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return (string) $user->id;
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
