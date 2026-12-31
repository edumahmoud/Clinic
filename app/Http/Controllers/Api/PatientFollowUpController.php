<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Booking\BranchTime;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The signed-in patient's own follow-ups, as a list of their own.
 *
 * A follow-up belongs to the patient, not to the visit that happened to ask for it. It
 * used to be reachable only nested inside an appointment, so when the visit behind it was
 * cancelled the row vanished from the patient's side entirely - a visit the doctor asked
 * them back for, and a booking the centre had already made, with nowhere to read it.
 *
 * Ownership is resolved through `patients.user_id`, the same rule the appointments list
 * keeps: a patient sees their own rows and nothing else.
 */
final class PatientFollowUpController extends Controller
{
    /** @var array<string, string> */
    private array $zones = [];

    public function index(Request $request): JsonResponse
    {
        $user = $this->user($request);

        $patientIds = DB::table('patients')->where('user_id', (string) $user->id)->pluck('id')->all();

        if ($patientIds === []) {
            return response()->json(['data' => []]);
        }

        $rows = DB::table('follow_ups as f')
            // The visit the follow-up became, when one was made: its hour and its branch
            // are what the patient reads once the desk has booked it.
            ->leftJoin('appointments as booked', 'booked.id', '=', 'f.booked_appointment_id')
            // The visit that asked for it, for the branch when nothing is booked yet.
            ->leftJoin('appointments as asked', 'asked.id', '=', 'f.appointment_id')
            ->leftJoin('doctor_profiles as dp', 'dp.id', '=', 'f.doctor_profile_id')
            ->leftJoin('users as du', 'du.id', '=', 'dp.user_id')
            ->leftJoin('providers as pr', 'pr.id', '=', 'f.provider_id')
            ->whereIn('f.patient_id', $patientIds)
            // A cancelled follow-up is not something the patient has left to do.
            ->where('f.state', '!=', 'cancelled')
            ->orderBy('f.due_on')
            ->orderBy('f.created_at')
            ->get([
                'f.id',
                'f.provider_id',
                'f.appointment_id',
                'f.due_on',
                'f.note',
                'f.state',
                'f.booked_appointment_id',
                'f.booked_at',
                'booked.starts_at as booked_starts_at',
                'booked.branch_id as booked_branch_id',
                'asked.branch_id as asked_branch_id',
                'du.name as doctor_name',
                'pr.display_name as provider_name',
            ]);

        $data = $rows->map(function (object $row): array {
            $bookedBranch = $row->booked_branch_id === null ? null : (string) $row->booked_branch_id;
            $branch = $bookedBranch ?? ($row->asked_branch_id === null ? null : (string) $row->asked_branch_id);
            $providerId = (string) $row->provider_id;

            return [
                'id' => (string) $row->id,
                'state' => (string) $row->state,
                'due_on' => (string) $row->due_on,
                'note' => $row->note === null ? null : (string) $row->note,
                'doctor_name' => $row->doctor_name === null ? null : (string) $row->doctor_name,
                'provider_name' => $row->provider_name === null ? null : (string) $row->provider_name,
                // The visit that asked for it, kept so the screen can say where it came from.
                'asked_appointment_id' => $row->appointment_id === null ? null : (string) $row->appointment_id,
                // The visit it became: named, with its hour in the branch's own timezone -
                // the same shape every other patient payload uses.
                'booked_appointment_id' => $row->booked_appointment_id === null ? null : (string) $row->booked_appointment_id,
                'booked_starts_at' => $row->booked_starts_at === null ? null : (string) $row->booked_starts_at,
                'branch_timezone' => $branch === null ? null : $this->zoneFor($providerId, $branch),
            ];
        })->values()->all();

        return response()->json(['data' => $data, 'meta' => ['total' => count($data)]]);
    }

    private function user(Request $request): User
    {
        /** @var User|null $user */
        $user = $request->user();

        abort_if($user === null, 401);

        return $user;
    }

    private function zoneFor(string $providerId, string $branchId): string
    {
        $key = $providerId.'|'.$branchId;

        return $this->zones[$key] ??= BranchTime::timezone($providerId, $branchId);
    }
}
