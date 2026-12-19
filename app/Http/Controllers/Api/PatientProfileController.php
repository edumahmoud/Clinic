<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Auth\PatientLogin;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The patient's own profile: what the mobile app shows on the account screen.
 *
 * The phone is the sign-in handle, so changing it moves the login with it: the user
 * row and the patient row change together, and the new number starts unverified
 * until a code proves it. Nothing here touches a booking or a price.
 */
final class PatientProfileController extends Controller
{
    public function __construct(private readonly PatientLogin $login) {}

    public function show(Request $request): JsonResponse
    {
        $user = $request->user();

        $patient = DB::table('patients')->where('user_id', (string) $user->id)->first();

        if ($patient === null) {
            return response()->json(['reason' => 'patient_profile_not_found'], 404);
        }

        return response()->json($this->payload($user, $patient));
    }

    public function update(Request $request): JsonResponse
    {
        $user = $request->user();

        $patient = DB::table('patients')->where('user_id', (string) $user->id)->first();

        if ($patient === null) {
            return response()->json(['reason' => 'patient_profile_not_found'], 404);
        }

        $data = $request->validate([
            'display_name' => ['sometimes', 'string', 'max:255'],
            'phone' => ['sometimes', 'string', 'max:20'],
            'date_of_birth' => ['sometimes', 'nullable', 'date', 'before:today'],
            'email' => ['sometimes', 'nullable', 'email', 'max:254'],
        ]);

        $changes = [];

        if (array_key_exists('display_name', $data)) {
            $name = trim((string) $data['display_name']);

            if ($name === '') {
                throw ValidationException::withMessages(['display_name' => 'display_name_required']);
            }

            $changes['display_name'] = $name;
        }

        if (array_key_exists('date_of_birth', $data)) {
            $changes['date_of_birth'] = $data['date_of_birth'];
        }

        if (array_key_exists('email', $data)) {
            $changes['email'] = $data['email'];
        }

        $newPhone = null;

        if (array_key_exists('phone', $data)) {
            $newPhone = $this->login->normalize((string) $data['phone']);

            if ($newPhone === null) {
                throw ValidationException::withMessages(['phone' => 'phone_invalid']);
            }

            $taken = User::query()
                ->where('phone', $newPhone)
                ->where('id', '!=', (string) $user->id)
                ->exists();

            if ($taken) {
                throw ValidationException::withMessages(['phone' => 'phone_taken']);
            }

            $changes['phone'] = $newPhone;
        }

        if ($changes === []) {
            return response()->json($this->payload($user, $patient));
        }

        DB::transaction(function () use ($changes, $newPhone, $patient, $user): void {
            DB::table('patients')->where('id', (string) $patient->id)->update([
                ...$changes,
                'updated_at' => now(),
            ]);

            if ($newPhone !== null) {
                // The new number is the sign-in handle from now on, and it is unproven
                // until a code is issued to it.
                DB::table('users')->where('id', (string) $user->id)->update([
                    'phone' => $newPhone,
                    'phone_verified_at' => null,
                    'updated_at' => now(),
                ]);
            }
        });

        $fresh = DB::table('patients')->where('id', (string) $patient->id)->first();

        return response()->json($this->payload($user->fresh(), $fresh));
    }

    /**
     * The one shape the app reads, whether it just signed in or just saved.
     *
     * @return array{user: array{id: string, name: string, phone: string|null}, patient: array<string, mixed>}
     */
    private function payload(User $user, object $patient): array
    {
        /** @var array<string, mixed> $row */
        $row = (array) $patient;

        return [
            'user' => [
                'id' => (string) $user->id,
                'name' => (string) $user->name,
                'phone' => $user->phone,
            ],
            'patient' => [
                'id' => (string) $row['id'],
                'display_name' => (string) $row['display_name'],
                'phone' => $row['phone'],
                'date_of_birth' => $row['date_of_birth'],
                'email' => $row['email'],
                'locale' => (string) $row['locale'],
                'status' => (string) $row['status'],
            ],
        ];
    }
}
