<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\AnswersRefusals;
use App\Http\Controllers\Concerns\RecordsAudit;
use App\Http\Controllers\Controller;
use App\Http\Requests\AddProviderMemberRequest;
use App\Http\Requests\UpdateMemberBranchesRequest;
use App\Http\Requests\UpdateProviderMemberRequest;
use App\Models\User;
use App\Services\DoctorRegistration;
use App\Services\ProviderStaff;
use App\Services\StaffRefused;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Who works at this provider, and with what role.
 *
 * Reaching any method means the caller is an active member (`provider.access`) and
 * an active supervisor (`provider.staff`). What remains is the pair of invariants
 * the service enforces: no self-granting, and no provider left without a
 * supervisor.
 */
final class ProviderStaffController extends Controller
{
    use AnswersRefusals;
    use RecordsAudit;

    public function __construct(private readonly ProviderStaff $staff) {}

    public function index(Request $request, string $provider): JsonResponse
    {
        return response()->json(['data' => $this->staff->members($provider, false, $this->user($request))]);
    }

    public function store(AddProviderMemberRequest $request, string $provider): JsonResponse
    {
        $actor = $this->user($request);

        return $this->attempt(function () use ($request, $provider, $actor): JsonResponse {
            $added = $this->staff->add($provider, $actor, $request->validated());
            // The member's key is `membership_id` in the row the service answers with.
            $membershipId = $this->idOf($added, 'membership_id') ?? $this->idOf($added);

            $this->recordDoctor($provider, $request);

            // The answer is the member as it stands after the doctor's own row exists: a
            // caller that has just hired a doctor needs the profile id to hang the face
            // and the services on, and matching the doctor by name afterwards is a guess
            // that silently loses the upload when two doctors share a name.
            $member = $membershipId === null ? $added : ($this->memberRow($provider, $membershipId) ?? $added);

            $this->audit($request, $provider, 'member.added', 'provider_membership', $membershipId, [], $member);

            return response()->json($member, 201);
        });
    }

    public function update(UpdateProviderMemberRequest $request, string $provider, string $membership): JsonResponse
    {
        $actor = $this->user($request);

        return $this->attempt(function () use ($request, $provider, $membership, $actor): JsonResponse {
            $before = $this->memberSnapshot($provider, $membership);

            $member = $this->staff->update($provider, $membership, $actor, $request->validated());

            // A member whose post is a doctor is finished here as well: the affiliation is
            // what lets the catalogue put him on a service, and until now it was only
            // written when the member was first added. A centre that hired a doctor before
            // the syndicate number or the speciality existed could never schedule him.
            $this->affiliateMember($provider, $membership, $request->validated());

            $this->audit(
                $request,
                $provider,
                'member.updated',
                'provider_membership',
                $membership,
                $before,
                $this->memberSnapshot($provider, $membership),
            );

            return response()->json($member);
        });
    }

    public function suspend(Request $request, string $provider, string $membership): JsonResponse
    {
        $actor = $this->user($request);

        return $this->attempt(function () use ($request, $provider, $membership, $actor): JsonResponse {
            $before = $this->memberSnapshot($provider, $membership);

            $member = $this->staff->suspend($provider, $membership, $actor);

            $this->audit(
                $request,
                $provider,
                'member.suspended',
                'provider_membership',
                $membership,
                $before,
                $this->memberSnapshot($provider, $membership),
            );

            return response()->json($member);
        });
    }

    /**
     * Takes a member off the team.
     *
     * Revoked, not deleted: the row stops being a way in and stops being on the list, and
     * every record of the person's work keeps their name.
     */
    public function destroy(Request $request, string $provider, string $membership): JsonResponse
    {
        $actor = $this->user($request);

        return $this->attempt(function () use ($request, $provider, $membership, $actor): JsonResponse {
            $before = $this->memberSnapshot($provider, $membership);

            $member = $this->staff->remove($provider, $membership, $actor);

            $this->audit(
                $request,
                $provider,
                'member.removed',
                'provider_membership',
                $membership,
                $before,
                $this->memberSnapshot($provider, $membership),
            );

            return response()->json($member);
        });
    }

    public function activate(Request $request, string $provider, string $membership): JsonResponse
    {
        $actor = $this->user($request);

        return $this->attempt(function () use ($request, $provider, $membership, $actor): JsonResponse {
            $before = $this->memberSnapshot($provider, $membership);

            $member = $this->staff->activate($provider, $membership, $actor);

            $this->audit(
                $request,
                $provider,
                'member.activated',
                'provider_membership',
                $membership,
                $before,
                $this->memberSnapshot($provider, $membership),
            );

            return response()->json($member);
        });
    }

    /**
     * Where a member works. An empty list is the whole centre; a list of branches means
     * the member's work lives there and nowhere else, because the desk, the visit and
     * the money all ask the branch they belong to.
     */
    public function branches(UpdateMemberBranchesRequest $request, string $provider, string $membership): JsonResponse
    {
        $actor = $this->user($request);

        return $this->attempt(function () use ($request, $provider, $membership, $actor): JsonResponse {
            $before = $this->memberSnapshot($provider, $membership);

            /** @var array<int, string> $branchIds */
            $branchIds = array_values(array_unique(array_map('strval', $request->validated()['branch_ids'] ?? [])));

            $member = $this->staff->setBranches($provider, $membership, $actor, $branchIds);

            $this->audit(
                $request,
                $provider,
                'member.branches_changed',
                'provider_membership',
                $membership,
                $before,
                $this->memberSnapshot($provider, $membership),
            );

            return response()->json($member);
        });
    }

    /**
     * Hands the member a temporary password and holds the account to the change screen.
     *
     * The plain password appears in this one response and nowhere else: it is not stored
     * and it is not in the audit line the service writes.
     */
    public function resetPassword(Request $request, string $provider, string $membership): JsonResponse
    {
        $actor = $this->user($request);

        return $this->attempt(function () use ($provider, $membership, $actor): JsonResponse {
            $result = $this->staff->resetPassword($provider, $membership, $actor);

            return response()->json([
                'data' => $result['member'],
                'temporary_password' => $result['temporary_password'],
            ]);
        });
    }

    /**
     * What each job may open, and what the code falls back to before the clinic says.
     */
    public function roleDefaults(string $provider): JsonResponse
    {
        return response()->json(['roles' => $this->staff->roleDefaults($provider)]);
    }

    /**
     * What a job may open, decided once for everyone who holds it.
     *
     * The set replaces the capability grants of every active member in that role; each
     * member's own row is still edited on its own, and the supervisor's role is refused
     * because it holds every capability by definition.
     */
    public function setRoleCapabilities(Request $request, string $provider, string $post): JsonResponse
    {
        $data = $request->validate([
            'capabilities' => ['present', 'array'],
            'capabilities.*' => ['string', Rule::in(['finance', 'collection', 'clinical', 'staff', 'reports', 'operations', 'booking', 'calls'])],
        ]);

        /** @var array<int, string> $capabilities */
        $capabilities = array_values(array_unique(array_map('strval', $data['capabilities'])));
        $actor = $this->user($request);

        return $this->attempt(function () use ($request, $provider, $post, $capabilities, $actor): JsonResponse {
            $result = $this->staff->setRoleCapabilities($provider, $post, $actor, $capabilities);

            $this->audit(
                $request,
                $provider,
                'role.capabilities',
                'provider_role',
                null,
                [],
                [
                    // The post, because two posts share one role and the entry has to say
                    // which of them was rewritten.
                    'post' => $post,
                    'role' => $result['role'],
                    'capabilities' => $capabilities,
                    'updated' => $result['updated'],
                    'overridden' => $result['overridden'],
                ],
            );

            return response()->json($result);
        });
    }

    /**
     * The membership and the grants that hang off it, as the audit entry keeps them.
     *
     * The roles and capabilities are the part of a membership that actually changes
     * access, so they are recorded with it.
     *
     * @return array<string, mixed>
     */
    private function memberSnapshot(string $providerId, string $membershipId): array
    {
        $membership = DB::table('provider_memberships')
            ->where('provider_id', $providerId)
            ->where('id', $membershipId)
            ->first(['user_id', 'status', 'starts_at', 'ends_at']);

        if ($membership === null) {
            return [];
        }

        /** @var array<string, mixed> $row */
        $row = (array) $membership;

        $row['roles'] = DB::table('provider_role_assignments')
            ->where('provider_id', $providerId)
            ->where('membership_id', $membershipId)
            ->where('status', 'active')
            ->whereNull('revoked_at')
            ->pluck('role')
            ->all();

        $row['capabilities'] = DB::table('provider_capability_assignments')
            ->where('provider_id', $providerId)
            ->where('membership_id', $membershipId)
            ->where('status', 'active')
            ->whereNull('revoked_at')
            ->pluck('capability')
            ->all();

        return $row;
    }

    /**
     * A string field from a service result, for use as an entity id.
     *
     * @param  array<string, mixed>  $row
     */
    private function idOf(array $row, string $key = 'id'): ?string
    {
        $value = $row[$key] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }

    private function user(Request $request): string
    {
        $user = $request->user();

        abort_unless($user instanceof User, 401);

        return $user->id;
    }

    /**
     * A doctor's own facts, written once the membership exists: the syndicate number
     * that makes the profile a doctor's, and the speciality the centre files them
     * under. A member who is not a doctor carries neither, and an account hired
     * without them keeps the profile it already had.
     */
    private function recordDoctor(string $provider, AddProviderMemberRequest $request): void
    {
        $data = $request->validated();

        if (($data['role'] ?? null) !== 'doctor') {
            return;
        }

        $email = isset($data['email']) && is_string($data['email']) ? mb_strtolower(trim($data['email'])) : '';
        $userId = isset($data['user_id']) && is_string($data['user_id'])
            ? $data['user_id']
            : ($email === '' ? null : DB::table('users')->where('email', $email)->value('id'));

        if (! is_string($userId) || $userId === '') {
            return;
        }

        $this->writeAffiliation($provider, $userId, $data);
    }

    /**
     * The same row for a member who is already in the team.
     *
     * The post on the membership decides, not the payload: a member who is a doctor gets
     * his affiliation whether he was hired as one or became one later.
     *
     * @param  array<string, mixed>  $data
     */
    private function affiliateMember(string $provider, string $membership, array $data): void
    {
        $member = DB::table('provider_memberships')
            ->where('provider_id', $provider)
            ->where('id', $membership)
            ->first(['user_id', 'post']);

        if ($member === null || (string) $member->post !== 'doctor') {
            return;
        }

        $this->writeAffiliation($provider, (string) $member->user_id, $data);
    }

    /**
     * The doctor's profile and the centre's affiliation, written or brought back to active.
     *
     * @param  array<string, mixed>  $data
     */
    private function writeAffiliation(string $provider, string $userId, array $data): void
    {

        $license = isset($data['syndicate_number']) && is_string($data['syndicate_number'])
            ? trim($data['syndicate_number'])
            : '';

        // The profile is created either way: a doctor hired before the syndicate number
        // arrives still exists, and the team list says what is still owed. Without the
        // number the profile is `pending`, which the clinical rules refuse - the same
        // refusal the doctor would meet at their first visit, said early instead.
        if (DB::table('doctor_profiles')->where('user_id', $userId)->doesntExist()) {
            (new DoctorRegistration)->register($userId, $license === '' ? null : $license);
        }

        $profileId = DB::table('doctor_profiles')->where('user_id', $userId)->value('id');

        if (! is_string($profileId)) {
            return;
        }

        $profileVerified = (string) DB::table('doctor_profiles')->where('id', $profileId)->value('verification_status') === 'verified';

        // Whether the caller said anything about the speciality at all. A form that edits
        // the post, the grants or the phone says nothing about it, and a write that reads
        // the missing key as null wipes what the doctor's screen shows - which is what
        // happened: saving a member erased her speciality.
        $specialtyGiven = array_key_exists('specialty_id', $data);
        $specialty = isset($data['specialty_id']) && is_string($data['specialty_id']) ? $data['specialty_id'] : null;

        if ($specialty !== null) {
            $own = DB::table('specialties')->where('provider_id', $provider)->where('id', $specialty)->exists();
            $specialty = $own ? $specialty : null;
        }

        $now = now();
        $existing = DB::table('doctor_affiliations')
            ->where('provider_id', $provider)
            ->where('doctor_profile_id', $profileId)
            ->first(['id', 'verification_status']);

        if ($existing !== null) {
            // A verified affiliation is the centre's own word about this doctor, and an
            // edit is not a reason to take it back: the profile may still be waiting on a
            // syndicate number, and that is the profile's business, not the affiliation's.
            // So the row never falls from verified to pending - it only ever follows the
            // profile upwards.
            $alreadyVerified = (string) ($existing->verification_status ?? '') === 'verified';

            $change = [
                'status' => 'active',
                'verification_status' => $profileVerified || $alreadyVerified ? 'verified' : 'pending',
                'updated_at' => $now,
            ];

            // Only the request that names a speciality may change it: an edit that leaves
            // it out keeps what is there.
            if ($specialtyGiven) {
                $change['specialty_id'] = $specialty;
            }

            DB::table('doctor_affiliations')
                ->where('provider_id', $provider)
                ->where('id', (string) $existing->id)
                ->update($change);

            return;
        }

        DB::table('doctor_affiliations')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $provider,
            'doctor_profile_id' => $profileId,
            'branch_id' => null,
            'specialty_id' => $specialty,
            'status' => 'active',
            'verification_status' => $profileVerified ? 'verified' : 'pending',
            'starts_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    /**
     * One member, as the team list reads it.
     *
     * @return array<string, mixed>|null
     */
    private function memberRow(string $provider, string $membershipId): ?array
    {
        foreach ($this->staff->members($provider) as $member) {
            /** @var array<string, mixed> $row */
            $row = (array) $member;

            if (($row['membership_id'] ?? null) === $membershipId) {
                return $row;
            }
        }

        return null;
    }

    private function attempt(callable $work): JsonResponse
    {
        try {
            return $work();
        } catch (StaffRefused $refused) {
            return $this->refusal($refused);
        }
    }
}
