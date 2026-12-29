<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Authorization\ProviderAccess;
use App\Http\Controllers\Concerns\RecordsAudit;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The centre vouching for its own doctor.
 *
 * A doctor hired before their syndicate number arrived has a profile the platform has not
 * verified, and the centre is the one holding the licence. Verifying is the manager's own
 * act: it marks the profile verified, and the affiliation that hired them here, which is
 * what the patient-facing catalogue and the desk's booking wizard read. Another centre's
 * doctor is not this centre's to vouch for, and is not found at all.
 */
final class ProviderDoctorVerificationController extends Controller
{
    use RecordsAudit;

    public function store(Request $request, string $provider, string $doctor): JsonResponse
    {
        $this->authorise($request, $provider);

        // The affiliation is what ties the profile to this centre, and it is the row the
        // catalogue reads. No affiliation here means no doctor of ours to verify.
        $affiliation = DB::table('doctor_affiliations')
            ->where('provider_id', $provider)
            ->where('doctor_profile_id', $doctor)
            ->first(['id', 'verification_status']);

        abort_if($affiliation === null, 404);

        $now = now();

        $before = (string) DB::table('doctor_profiles')->where('id', $doctor)->value('verification_status');

        if ($before !== 'verified') {
            DB::table('doctor_profiles')->where('id', $doctor)->update([
                'verification_status' => 'verified',
                'verified_at' => $now,
                'updated_at' => $now,
            ]);
        }

        if ((string) $affiliation->verification_status !== 'verified') {
            DB::table('doctor_affiliations')->where('id', (string) $affiliation->id)->update([
                'verification_status' => 'verified',
                'updated_at' => $now,
            ]);
        }

        // Nothing changed on a second press, so nothing is recorded as a change.
        if ($before !== 'verified' || (string) $affiliation->verification_status !== 'verified') {
            $this->audit(
                $request,
                $provider,
                'doctor.verified',
                'doctor_profile',
                $doctor,
                ['verification_status' => $before],
                ['verification_status' => 'verified'],
            );
        }

        return response()->json([
            'doctor_id' => $doctor,
            'verification_status' => 'verified',
        ]);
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
}
