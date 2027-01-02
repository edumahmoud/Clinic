<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Auth\PatientLogin;
use App\Auth\PatientLoginRefused;
use App\Http\Controllers\Controller;
use App\Media\UploadedImage;
use App\Models\User;
use App\Patient\PatientProfile;
use App\Support\AccountPhoto;
use App\Support\PatientPhoto;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The patient's own profile: what the mobile app shows on the account screen.
 *
 * The phone is the sign-in handle, so it does not change because it was typed. A new
 * number is proved first: the request answers "pending", a code goes to the new number,
 * and only the confirmation moves the login onto it. Until then the old number keeps
 * working, which is what makes a typo harmless and a squatter's claim pointless.
 *
 * The name, the date of birth and the email are the patient's own record and change
 * immediately; nothing here touches a booking or a price.
 */
final class PatientProfileController extends Controller
{
    public function __construct(
        private readonly PatientLogin $login,
        private readonly PatientProfile $profiles,
    ) {}

    public function show(Request $request): JsonResponse
    {
        $user = $this->user($request);

        $patient = $this->profiles->forUser((string) $user->id);

        if ($patient === null) {
            return response()->json(['reason' => 'patient_profile_not_found'], 404);
        }

        return response()->json($this->payload($user, $patient));
    }

    public function update(Request $request): JsonResponse
    {
        $user = $this->user($request);

        $patient = $this->profiles->forUser((string) $user->id);

        if ($patient === null) {
            return response()->json(['reason' => 'patient_profile_not_found'], 404);
        }

        $data = $request->validate([
            'display_name' => ['sometimes', 'string', 'max:255'],
            'phone' => ['sometimes', 'string', 'max:20'],
            // `birthdate` is the name the app sends everywhere - registration, sign-in
            // and the appointment cards - so it is the one this route reads. The older
            // `date_of_birth` is still accepted for a client that has not moved yet.
            'birthdate' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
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

        if (array_key_exists('birthdate', $data)) {
            $changes['date_of_birth'] = $data['birthdate'];
        } elseif (array_key_exists('date_of_birth', $data)) {
            $changes['date_of_birth'] = $data['date_of_birth'];
        }

        if (array_key_exists('email', $data)) {
            $changes['email'] = $data['email'];
        }

        if ($changes !== []) {
            DB::table('patients')->where('id', (string) $patient->id)->update([
                ...$changes,
                'updated_at' => now(),
            ]);
        }

        if (! array_key_exists('phone', $data)) {
            $fresh = $this->profiles->forUser((string) $user->id);

            return response()->json($this->payload($user->fresh() ?? $user, $fresh));
        }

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

        try {
            $issued = $this->login->issuePhoneChange($user, $newPhone);
        } catch (PatientLoginRefused $refused) {
            return response()->json(
                array_filter(['reason' => $refused->reason, 'retry_after' => $refused->retryAfter]),
                $refused->status,
                $refused->retryAfter === null ? [] : ['Retry-After' => (string) $refused->retryAfter],
            );
        }

        $body = [
            'phone_change_pending' => true,
            'phone' => $newPhone,
            'expires_in' => $this->login->ttlSeconds(),
        ];

        $demoCode = $this->login->demoCodeFor($issued, $newPhone);

        if ($demoCode !== null) {
            $body['demo_code'] = $demoCode;
        }

        // 202: the number was accepted for proof, not changed.
        return response()->json($body, 202);
    }

    /**
     * The patient's own picture: one file, replaced in place.
     *
     * The app draws it on the account screen, so the answer is the same profile shape
     * the screen already reads - a photo that saved but did not come back is a broken
     * screen, not a saved photo.
     */
    public function uploadPhoto(Request $request): JsonResponse
    {
        $user = $this->user($request);

        $patient = $this->profiles->forUser((string) $user->id);

        if ($patient === null) {
            return response()->json(['reason' => 'patient_profile_not_found'], 404);
        }

        $request->validate([
            'photo' => ['required', 'image', 'mimes:jpeg,jpg,png,webp', 'max:2048'],
        ]);

        $file = $request->file('photo');

        if ($file === null) {
            throw ValidationException::withMessages(['photo' => 'photo_required']);
        }

        $bytes = (string) file_get_contents($file->getRealPath());

        // One format on the way in: whatever the phone sent, the row keeps WebP, and the
        // answer says image/webp so every reader decodes the same thing.
        $image = UploadedImage::webp($bytes, (string) ($file->getMimeType() ?: 'image/jpeg'));
        $bytes = $image['bytes'];

        if ($bytes === '') {
            return response()->json(['reason' => 'photo_not_stored'], 500);
        }

        /** @var array<string, mixed> $row */
        $row = (array) $patient;
        $patientId = (string) $row['id'];
        $now = now();
        // The address carries a version of this row, so a replacement has to change it.
        // The column keeps microseconds; a Carbon handed to the query builder is written
        // without them, and two uploads in the same second then shared one address - the
        // app kept the old face out of its cache and nothing said why.
        $stamp = $now->format('Y-m-d H:i:s.u');

        // One picture per patient, replaced in place: the row is the picture.
        DB::table('patient_photos')->upsert([[
            'id' => (string) Str::uuid(),
            'patient_id' => $patientId,
            'mime_type' => $image['mime_type'],
            'byte_size' => strlen($bytes),
            'bytes_base64' => base64_encode($bytes),
            'created_at' => $stamp,
            'updated_at' => $stamp,
        ]], ['patient_id'], ['mime_type', 'byte_size', 'bytes_base64', 'updated_at']);

        // The URL carries a version drawn from the bytes themselves, so a replaced
        // picture is not the old one out of the app's cache - and two uploads in the
        // same second are still two different pictures.
        DB::table('patients')->where('id', $patientId)->update([
            // The version of the bytes, not an address: a link carries a token that
            // dies minutes later, and one written down here outlived its own life and
            // left every later read with a 403. The address is drawn when it is read.
            'photo_url' => PatientPhoto::version($patientId),
            'updated_at' => $now,
        ]);

        $fresh = $this->profiles->forUser((string) $user->id);

        return response()->json($this->payload($user->fresh() ?? $user, $fresh));
    }

    /**
     * The app's own shape for the picture: `{photo_url}` and nothing else.
     *
     * The app posts one file and reads one field; the profile payload it also reads
     * carries the same URL under `patient`.
     */
    public function storePhoto(Request $request): JsonResponse
    {
        $answer = $this->uploadPhoto($request);

        return response()->json(['photo_url' => $answer->getData(true)['patient']['photo_url'] ?? null], $answer->getStatusCode());
    }

    /** Clearing is the same shape, with null: the app draws its own placeholder. */
    public function destroyPhoto(Request $request): JsonResponse
    {
        $answer = $this->deletePhoto($request);

        return response()->json(['photo_url' => null], $answer->getStatusCode());
    }

    /**
     * Take the picture off the account.
     *
     * The app draws its own placeholder when the answer is null, so clearing is a
     * successful answer and not an error: the row and the file both go.
     */
    public function deletePhoto(Request $request): JsonResponse
    {
        $user = $this->user($request);

        $patient = $this->profiles->forUser((string) $user->id);

        if ($patient === null) {
            return response()->json(['reason' => 'patient_profile_not_found'], 404);
        }

        /** @var array<string, mixed> $row */
        $row = (array) $patient;

        DB::table('patient_photos')->where('patient_id', (string) $row['id'])->delete();

        DB::table('patients')->where('id', (string) $row['id'])->update([
            'photo_url' => null,
            'updated_at' => now(),
        ]);

        $fresh = $this->profiles->forUser((string) $user->id);

        return response()->json($this->payload($user->fresh() ?? $user, $fresh));
    }

    /**
     * Prove the new number and move the login onto it.
     */
    public function confirmPhone(Request $request): JsonResponse
    {
        $user = $this->user($request);

        $patient = $this->profiles->forUser((string) $user->id);

        if ($patient === null) {
            return response()->json(['reason' => 'patient_profile_not_found'], 404);
        }

        $data = $request->validate([
            'phone' => ['required', 'string', 'max:20'],
            'code' => ['required', 'string', 'max:8'],
        ]);

        $newPhone = $this->login->normalize((string) $data['phone']);

        if ($newPhone === null) {
            throw ValidationException::withMessages(['phone' => 'phone_invalid']);
        }

        try {
            $confirmed = $this->login->confirmPhoneChange($user, $newPhone, (string) $data['code']);
        } catch (PatientLoginRefused $refused) {
            return response()->json(
                array_filter(['reason' => $refused->reason, 'retry_after' => $refused->retryAfter]),
                $refused->status,
                $refused->retryAfter === null ? [] : ['Retry-After' => (string) $refused->retryAfter],
            );
        }

        if (! $confirmed) {
            throw ValidationException::withMessages(['code' => 'code_invalid']);
        }

        $fresh = $this->profiles->forUser((string) $user->id);

        return response()->json($this->payload($user->fresh() ?? $user, $fresh));
    }

    /**
     * The picture back, as bytes.
     *
     * Reached only with a valid signature: the `signed` middleware has already run, so
     * the link was minted for a reader who may see this patient and has not expired.
     * Nothing but the picture is answered here, and no shared cache keeps a copy.
     */
    public function showPhoto(Request $request, string $patient): Response
    {
        // The link is minted for a reader who may already see this patient and lives for
        // minutes. A token in the query is the credential, because an image widget cannot
        // carry a bearer header - the same reason the medical attachments hand out links.
        abort_unless(PatientPhoto::linkIsValid($request->query('token'), $patient), 403, 'photo_link_invalid');

        $row = DB::table('patient_photos')->where('patient_id', $patient)->first();

        if ($row === null) {
            throw new NotFoundHttpException(__('errors.not_found.photo'));
        }

        /** @var array<string, mixed> $photo */
        $photo = (array) $row;

        return response((string) base64_decode((string) $photo['bytes_base64'], true), 200, [
            'Content-Type' => (string) $photo['mime_type'],
            'Content-Length' => (string) $photo['byte_size'],
            // Private, because a face is the patient's: a shared cache may not keep it,
            // and the browser's own copy lasts no longer than the link that fetched it.
            'Cache-Control' => 'private, max-age='.(PatientPhoto::LINK_MINUTES * 60),
        ]);
    }

    private function user(Request $request): User
    {
        $user = $request->user();

        abort_unless($user instanceof User, 401);

        return $user;
    }

    /**
     * The one shape the app reads, whether it just signed in or just saved.
     *
     * @return array{user: array{id: string, name: string, phone: string|null}, patient: array<string, mixed>}
     */
    private function payload(User $user, ?object $patient): array
    {
        /** @var array<string, mixed> $row */
        $row = $patient === null ? [] : (array) $patient;

        $stored = $row['date_of_birth'] ?? null;
        $birthdate = is_string($stored) && $stored !== '' ? substr($stored, 0, 10) : null;

        return [
            'user' => [
                'id' => (string) $user->id,
                'name' => (string) $user->name,
                'phone' => $user->phone,
            ],
            'patient' => [
                'id' => (string) ($row['id'] ?? ''),
                'display_name' => (string) ($row['display_name'] ?? ''),
                'phone' => $row['phone'] ?? null,
                // The one name the app reads, and the age counted from the date itself
                // so the birthday is the day it changes. `date_of_birth` stays for a
                // client that still asks for it.
                'birthdate' => $birthdate,
                'age' => $birthdate === null ? null : (int) Carbon::parse($birthdate)->age,
                'date_of_birth' => $birthdate,
                'email' => $row['email'] ?? null,
                'locale' => (string) ($row['locale'] ?? 'ar'),
                'status' => (string) ($row['status'] ?? 'active'),
                // The owner's own face: an address that does not die. The signed,
                // ten-minute link stays for a member of staff reading a patient.
                'photo_url' => AccountPhoto::urlFor((string) $user->id),
            ],
        ];
    }
}
