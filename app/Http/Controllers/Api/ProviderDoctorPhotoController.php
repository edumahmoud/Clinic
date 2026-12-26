<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Media\UploadedImage;
use App\Authorization\ProviderAccess;
use App\Http\Controllers\Concerns\RecordsAudit;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * A doctor's face, put there by the centre that hired them.
 *
 * The doctor's own account can upload its picture, but a doctor who has never signed in
 * cannot, and the patient choosing between two names is reading faces. So the supervisor
 * may set it: the bytes go to the same row the doctor's own upload writes (`user_avatars`),
 * and the URL the marketplace publishes is the same versioned one - there is no second
 * picture and no second address.
 */
final class ProviderDoctorPhotoController extends Controller
{
    use RecordsAudit;

    public function store(Request $request, string $provider, string $doctor): JsonResponse
    {
        $this->authorise($request, $provider);
        $userId = $this->doctorUser($provider, $doctor);

        $request->validate([
            'photo' => ['required', 'image', 'mimes:jpeg,jpg,png,webp', 'max:2048'],
        ]);

        $file = $request->file('photo');

        if ($file === null) {
            throw ValidationException::withMessages(['photo' => 'photo_required']);
        }

        $bytes = file_get_contents($file->getRealPath());

        // One format on the way in: whatever the phone sent, the row keeps WebP, and the
        // answer says image/webp so every reader decodes the same thing.
        $image = UploadedImage::webp($bytes, (string) ($file->getMimeType() ?: 'image/jpeg'));
        $bytes = $image['bytes'];


        if (! is_string($bytes) || $bytes === '') {
            return response()->json(['reason' => 'photo_not_stored'], 500);
        }

        $now = now();
        $checksum = hash('sha256', $bytes);

        DB::table('user_avatars')->upsert([[
            'id' => (string) Str::uuid(),
            'user_id' => $userId,
            'mime_type' => $image['mime_type'],
            'byte_size' => strlen($bytes),
            'bytes_base64' => base64_encode($bytes),
            'checksum' => $checksum,
            'created_at' => $now,
            'updated_at' => $now,
        ]], ['user_id'], ['mime_type', 'byte_size', 'bytes_base64', 'checksum', 'updated_at']);

        // The address carries the bytes, so a replaced face is a new address and no
        // screen keeps drawing the old one.
        $path = route('doctors.photo.show', ['doctor' => $doctor, 'v' => substr($checksum, 0, 12)], false);

        DB::table('doctor_profiles')->where('id', $doctor)->update(['photo_url' => $path, 'updated_at' => $now]);
        DB::table('users')->where('id', $userId)->update(['photo_url' => $path, 'updated_at' => $now]);

        $this->audit($request, $provider, 'doctor.photo_updated', 'doctor_profile', $doctor, [], ['photo_url' => $path]);

        return response()->json(['doctor_id' => $doctor, 'photo_url' => $path]);
    }

    public function destroy(Request $request, string $provider, string $doctor): JsonResponse
    {
        $this->authorise($request, $provider);
        $userId = $this->doctorUser($provider, $doctor);

        DB::table('user_avatars')->where('user_id', $userId)->delete();
        DB::table('doctor_profiles')->where('id', $doctor)->update(['photo_url' => null, 'updated_at' => now()]);

        // The account's own address is only cleared when it was this picture: a doctor may
        // have set a picture from their own account, and that one is theirs.
        $own = DB::table('users')->where('id', $userId)->value('photo_url');

        if (is_string($own) && str_contains($own, '/doctors/'.$doctor.'/photo')) {
            DB::table('users')->where('id', $userId)->update(['photo_url' => null, 'updated_at' => now()]);
        }

        $this->audit($request, $provider, 'doctor.photo_removed', 'doctor_profile', $doctor, [], []);

        return response()->json(['doctor_id' => $doctor, 'photo_url' => null]);
    }

    private function authorise(Request $request, string $provider): void
    {
        /** @var User $user */
        $user = $request->user();

        abort_unless(
            (new ProviderAccess((string) $user->id))->hasRole($provider, 'provider_supervisor'),
            403,
            'supervisor_required',
        );
    }

    /**
     * The account behind the doctor profile, and proof it works at this centre.
     *
     * A profile id from another centre is not a 403: it is not this centre's doctor, and
     * the answer is the same 404 an id that does not exist gets.
     */
    private function doctorUser(string $provider, string $doctor): string
    {
        $userId = DB::table('doctor_profiles')->where('id', $doctor)->value('user_id');

        abort_if(! is_string($userId), 404);

        $belongs = DB::table('provider_memberships')
            ->where('provider_id', $provider)
            ->where('user_id', $userId)
            ->where('status', 'active')
            ->exists();

        abort_unless($belongs, 404);

        return $userId;
    }
}
