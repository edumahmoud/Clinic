<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\AnswersRefusals;
use App\Http\Controllers\Controller;
use App\Medical\MedicalOrders;
use App\Medical\MedicalRefused;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The orders a visit leaves behind, for the clinic and for the patient.
 *
 * The service owns who may write and who may read; this controller only turns the
 * request into a call and the refusal into the status the client already understands.
 */
final class MedicalOrderController extends Controller
{
    use AnswersRefusals;

    public function __construct(private readonly MedicalOrders $orders) {}

    public function index(Request $request, string $provider, string $appointment): JsonResponse
    {
        $actor = $this->user($request);

        return $this->attempt(fn (): JsonResponse => response()->json([
            'data' => $this->orders->forAppointment($provider, $appointment, $actor),
        ]));
    }

    public function store(Request $request, string $provider, string $appointment): JsonResponse
    {
        $actor = $this->user($request);

        $data = $request->validate([
            'type' => ['required', 'string', 'in:lab,imaging,procedure'],
            'title' => ['required', 'string', 'max:200'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'visible_to_patient' => ['nullable', 'boolean'],
        ]);

        return $this->attempt(fn (): JsonResponse => response()->json(
            $this->orders->create($provider, $appointment, $actor, $data),
            201,
        ));
    }

    public function forPatient(Request $request, string $appointment): JsonResponse
    {
        $actor = $this->user($request);

        return $this->attempt(fn (): JsonResponse => response()->json([
            'data' => $this->orders->forPatient($appointment, $actor),
        ]));
    }

    private function user(Request $request): string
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
