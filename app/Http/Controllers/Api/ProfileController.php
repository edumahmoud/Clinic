<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Audit\AuditLog;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\AccountPhoto;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The signed-in user's own patient and doctor records.
 *
 * A booking needs a patient id and an offering needs a doctor profile, and neither
 * could be discovered over HTTP before this. Both are the caller's own: the ids come
 * from the authenticated account, never from the request body.
 */
final class ProfileController extends Controller
{
    public function showPatient(Request $request): JsonResponse
    {
        $patient = DB::table('patients')->where('user_id', $this->user($request))->first();

        if ($patient === null) {
            return response()->json(['reason' => 'patient_profile_not_found'], 404);
        }

        /** @var array<string, mixed> $row */
        $row = (array) $patient;

        return response()->json([
            'patient' => [
                'id' => (string) $row['id'],
                'display_name' => (string) $row['display_name'],
                'birthdate' => $this->birthdate($row['date_of_birth'] ?? null),
                'age' => $this->age($row['date_of_birth'] ?? null),
                'phone' => $row['phone'],
                'locale' => (string) $row['locale'],
                'status' => (string) $row['status'],
                // Drawn now, from the row that holds the bytes: a link minted at
                // upload time died ten minutes later and every read after that handed
                // the app a 403 it could only draw as nothing.
                // The caller's own face, from the door that needs no expiring token.
                'photo_url' => AccountPhoto::urlFor($this->user($request)),
            ],
        ]);
    }

    private function birthdate(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? substr($value, 0, 10) : null;
    }

    private function age(mixed $value): ?int
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        return (int) Carbon::parse($value)->age;
    }

    public function storePatient(Request $request): JsonResponse
    {
        $userId = $this->user($request);

        $existing = DB::table('patients')->where('user_id', $userId)->value('id');

        if ($existing !== null) {
            return $this->showPatient($request);
        }

        $data = $request->validate([
            'display_name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:20'],
            'locale' => ['nullable', 'string', 'max:10'],
            'birthdate' => [
                'nullable',
                'date_format:Y-m-d',
                'before_or_equal:today',
                'after_or_equal:'.now()->subYears(120)->format('Y-m-d'),
            ],
        ]);

        // A centre can open a record at the counter before the person has an account:
        // a name and the number they gave, and no login. This is where that record is
        // claimed - matched on the account's own verified number - so the visits booked
        // on it appear in the app instead of a second file being made beside it.
        $account = $request->user();
        $claimed = $this->unclaimedRecordFor($account instanceof User ? (string) ($account->phone ?? '') : '');

        if ($claimed !== null) {
            $patientId = (string) $claimed['id'];

            DB::table('patients')->where('id', $patientId)->update([
                'user_id' => $userId,
                // The patient's own spelling wins over what the desk typed, and the
                // date of birth the desk took is kept when they give none.
                'display_name' => (string) $data['display_name'],
                'date_of_birth' => $claimed['date_of_birth'] ?? ($data['birthdate'] ?? null),
                'locale' => (string) ($data['locale'] ?? ($claimed['locale'] ?? 'ar')),
                'updated_at' => now(),
            ]);

            return response()->json([
                'patient' => [
                    'id' => $patientId,
                    'display_name' => (string) $data['display_name'],
                    'claimed' => true,
                ],
            ]);
        }

        $id = (string) Str::uuid();
        $now = now();

        DB::table('patients')->insert([
            'id' => $id,
            'user_id' => $userId,
            'display_name' => (string) $data['display_name'],
            'birthdate' => $data['birthdate'] ?? null,
            'phone' => $data['phone'] ?? null,
            'locale' => (string) ($data['locale'] ?? 'ar'),
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return response()->json(['patient' => ['id' => $id, 'display_name' => (string) $data['display_name']]], 201);
    }

    public function showDoctor(Request $request): JsonResponse
    {
        $doctor = DB::table('doctor_profiles')->where('user_id', $this->user($request))->first();

        if ($doctor === null) {
            return response()->json(['reason' => 'doctor_profile_not_found'], 404);
        }

        /** @var array<string, mixed> $row */
        $row = (array) $doctor;

        return response()->json([
            'doctor' => [
                'id' => (string) $row['id'],
                'license_number' => (string) $row['license_number'],
                'verification_status' => (string) $row['verification_status'],
                'daily_appointment_limit' => $row['daily_appointment_limit'] === null
                    ? null
                    : (int) $row['daily_appointment_limit'],
            ],
        ]);
    }

    public function storeDoctor(Request $request): JsonResponse
    {
        $userId = $this->user($request);

        $existing = DB::table('doctor_profiles')->where('user_id', $userId)->value('id');

        if ($existing !== null) {
            return $this->showDoctor($request);
        }

        $data = $request->validate([
            'license_number' => ['required', 'string', 'min:4', 'max:60', 'regex:/^[0-9]+$/', 'unique:doctor_profiles,license_number'],
            'license_authority' => ['nullable', 'string', 'max:120'],
            'daily_appointment_limit' => ['nullable', 'integer', 'min:1', 'max:200'],
        ]);

        $id = (string) Str::uuid();
        $now = now();

        // Registration on the platform is the verification step (P2 decision).
        DB::table('doctor_profiles')->insert([
            'id' => $id,
            'user_id' => $userId,
            'license_number' => (string) $data['license_number'],
            'license_authority' => $data['license_authority'] ?? null,
            'verification_status' => 'verified',
            'verified_at' => $now,
            'daily_appointment_limit' => $data['daily_appointment_limit'] ?? null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return response()->json(['doctor' => ['id' => $id, 'verification_status' => 'verified']], 201);
    }

    /**
     * The doctor's own settings: how many visits a day they will take.
     *
     * `null` clears the limit. Nothing else about the profile is editable here, so a
     * licence number is never silently rewritten.
     */
    public function updateDoctor(Request $request): JsonResponse
    {
        $userId = $this->user($request);

        $doctorId = DB::table('doctor_profiles')->where('user_id', $userId)->value('id');

        if ($doctorId === null) {
            return response()->json(['reason' => 'doctor_profile_not_found'], 404);
        }

        $data = $request->validate([
            'daily_appointment_limit' => ['present', 'nullable', 'integer', 'min:1', 'max:200'],
        ]);

        $limit = $data['daily_appointment_limit'];
        $before = DB::table('doctor_profiles')->where('id', (string) $doctorId)->value('daily_appointment_limit');
        $providerIds = $this->providersOf($userId);

        DB::transaction(function () use ($doctorId, $limit, $before, $providerIds, $userId, $request): void {
            DB::table('doctor_profiles')->where('id', (string) $doctorId)->update([
                'daily_appointment_limit' => $limit,
                'updated_at' => now(),
            ]);

            // The limit decides how many patients the doctor takes in a day. It is the
            // doctor's own setting, and its effect is each clinic's, so the change is
            // recorded at every clinic the doctor works at.
            foreach ($providerIds as $providerId) {
                app(AuditLog::class)->record(
                    $providerId,
                    $userId,
                    null,
                    'doctor.daily_limit_changed',
                    'doctor_profile',
                    (string) $doctorId,
                    ['daily_appointment_limit' => $before],
                    ['daily_appointment_limit' => $limit],
                    null,
                    $request->ip(),
                );
            }
        });

        return $this->showDoctor($request);
    }

    /**
     * The providers where the doctor actually works, which is where a capacity rule is felt.
     *
     * @return list<string>
     */
    private function providersOf(string $userId): array
    {
        return DB::table('provider_memberships as m')
            ->join('provider_role_assignments as r', 'r.membership_id', '=', 'm.id')
            ->where('m.user_id', $userId)
            ->where('m.status', 'active')
            ->where('r.role', 'doctor')
            ->where('r.status', 'active')
            ->distinct()
            ->pluck('m.provider_id')
            ->map(static fn (mixed $value): string => (string) $value)
            ->all();
    }

    private function user(Request $request): string
    {
        $user = $request->user();

        abort_unless($user instanceof User, 401);

        return $user->id;
    }

    /**
     * The record a centre opened for this number before the person had an account.
     *
     * The comparison is the last nine digits, because the desk may have written
     * 01001234567 where the account holds +201001234567. Only a row nobody has claimed
     * is a candidate: a row that already carries a login is somebody else's.
     *
     * @return array<string, mixed>|null
     */
    private function unclaimedRecordFor(string $verifiedPhone): ?array
    {
        $digits = preg_replace('/\D+/', '', $verifiedPhone) ?? '';
        $tail = substr($digits, -9);

        if ($tail === '') {
            return null;
        }

        $rows = DB::table('patients')
            ->whereNull('user_id')
            ->where('phone', 'like', '%'.$tail)
            ->orderBy('created_at')
            ->get();

        foreach ($rows as $row) {
            $rowDigits = preg_replace('/\D+/', '', (string) ($row->phone ?? '')) ?? '';

            if (substr($rowDigits, -9) === $tail) {
                return (array) $row;
            }
        }

        return null;
    }
}
