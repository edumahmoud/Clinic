<?php

declare(strict_types=1);

namespace App\Services;

use App\Audit\AuditLog;
use App\Authorization\AccessCache;
use App\Authorization\ProviderAccess;
use App\Support\DoctorPhoto;
use App\Support\MemberPhoto;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Staff of one provider: who is a member, what role each holds, and the two
 * invariants the authorization matrix makes non-negotiable — nobody grants
 * themselves anything, and a provider never loses its last active supervisor.
 *
 * Every read and write is scoped by provider_id, so a membership identifier from
 * another tenant is a 404 rather than a cross-tenant edit.
 */
final class ProviderStaff
{
    /** The branch key MySQL cannot express as a partial index. */
    private const PROVIDER_WIDE = '00000000-0000-0000-0000-000000000000';

    /**
     * The two posts a clinic hires for most often, as the grants they carry.
     *
     * A preset, not a rule: it fills the capability list the manager would have ticked,
     * and the grants themselves stay the thing that decides. The reception desk works
     * the day and takes the money; the call centre books and confirms, and does neither
     * of the other two. Neither is matched on the job title.
     *
     * @var array<string, array<int, string>>
     */
    private const PRESETS = [
        // The desk does everything the phone line does, and then arrives the patient and
        // takes the money. The phone line books and nothing else: it does not check
        // anyone in, and it does not collect.
        'reception' => ['booking', 'operations', 'collection'],
        'call_center' => ['booking', 'calls'],
        'doctor' => ['clinical'],
        'accountant' => ['finance', 'collection', 'reports'],
        // The person who runs one branch: he books, answers the phone, arrives the patient,
        // takes the money, reads the reports and manages his own team and his own doctors'
        // week - all of it written on his branch. Not finance, so no refund and no void;
        // the catalogue, the prices and the centre's settings are refused by post.
        'branch_manager' => ['booking', 'calls', 'operations', 'collection', 'reports', 'staff'],
    ];

    /**
     * The posts a centre hires for, and the role each one holds.
     *
     * Two of them - the desk and the phone line - hold the same role, because what the
     * system lets a person do is decided by their grants. Their grants are not the same,
     * so the post is what a stored set, a screen and a member are keyed by: editing the
     * desk's permissions must not rewrite the call centre's.
     *
     * @var array<string, string>
     */
    private const POSTS = [
        'supervisor' => 'provider_supervisor',
        'reception' => 'booking_employee',
        'call_center' => 'booking_employee',
        'doctor' => 'doctor',
        'accountant' => 'accountant',
        // The person who runs one branch: the role the centre asked for beside its own
        // manager. What it opens is the owner's decision; the post exists so a branch
        // manager can be named and scoped while that decision is made.
        'branch_manager' => 'branch_manager',
    ];

    /**
     * What a post may open until the centre has said otherwise.
     *
     * The reception desk works the day and takes the money; the call centre books and
     * confirms, and does neither of the other two. The accountant sees the money and
     * takes it; the desk and the clinic itself are not theirs.
     *
     * @var array<string, array<int, string>>
     */
    private const POST_CAPABILITIES = [
        'supervisor' => [],
        // The desk is the call centre plus the door and the money: booking, operations,
        // collection. Finance - receipts, refunds, setting the amount - is not the desk's.
        'reception' => ['booking', 'operations', 'collection'],
        // The phone line takes the calls: booking to take a visit, and `calls` for the
        // queue itself. The desk books and collects but never takes a call, so the two
        // posts are told apart by a grant one holds and the other does not - not by the
        // absence of operations.
        'call_center' => ['booking', 'calls'],
        'doctor' => ['clinical'],
        // The accountant sees the money and takes it; the desk and the clinic itself are
        // not theirs. This is the set a hire takes when nobody names one - the preset the
        // screen sends carries its own list, which is the manager's choice, not this one.
        'accountant' => ['finance', 'collection', 'reports'],
        // The branch manager's set until the centre says otherwise. It is also what the
        // screen shows for the post, so a stored set and the code never disagree.
        'branch_manager' => ['booking', 'calls', 'collection', 'reports'],
    ];

    /** What the centre calls each post, in the order the screen lists them. */
    private const POST_TITLES = [
        'supervisor' => 'مدير المركز',
        'reception' => 'استقبال',
        'call_center' => 'كول سنتر',
        'doctor' => 'طبيب',
        'accountant' => 'محاسب',
        'branch_manager' => 'مدير الفرع',
    ];

    /**
     * The team, as the screen lists it.
     *
     * `$includeRevoked` is for the one reader that must still find a removed member: the
     * removal itself, which answers with the row it just revoked.
     *
     * @return array<int, array<string, mixed>>
     */
    public function members(string $providerId, bool $includeRevoked = false, ?string $actorId = null): array
    {
        // The team a manager sees is the team he manages: a branch manager reads his own
        // branch's members, and the centre's manager reads all of them.
        $scope = $actorId === null ? null : $this->staffBranchScope($providerId, $actorId);

        $memberships = DB::table('provider_memberships as m')
            ->join('users as u', 'u.id', '=', 'm.user_id')
            ->leftJoin('doctor_profiles as d', 'd.user_id', '=', 'm.user_id')
            // A doctor's specialty is the clinic's own list, held on the affiliation:
            // the team list names it next to the doctor, so it comes with the row.
            ->leftJoin('doctor_affiliations as a', function ($join) use ($providerId): void {
                $join->on('a.doctor_profile_id', '=', 'd.id')
                    ->where('a.provider_id', '=', $providerId);
            })
            ->leftJoin('specialties as sp', 'sp.id', '=', 'a.specialty_id')
            ->where('m.provider_id', $providerId)
            // A removed member is off the team: the row is revoked, and the list is the
            // team, not the archive. Their work keeps their name; this list does not.
            ->when(! $includeRevoked, static fn (Builder $query): Builder => $query->where('m.status', '<>', 'revoked'))
            ->when($scope !== null, static fn (Builder $query): Builder => $query->whereIn(
                'm.id',
                array_values(array_unique(array_merge(
                    DB::table('provider_capability_assignments')
                        ->where('provider_id', $providerId)
                        ->where('branch_id', $scope)
                        ->pluck('membership_id')
                        ->map(static fn ($id): string => (string) $id)
                        ->all(),
                    DB::table('provider_role_assignments')
                        ->where('provider_id', $providerId)
                        ->where('branch_id', $scope)
                        ->pluck('membership_id')
                        ->map(static fn ($id): string => (string) $id)
                        ->all(),
                ))),
            ))
            ->orderBy('u.name')
            ->get([
                'm.id',
                'm.user_id',
                'm.status',
                'm.starts_at',
                'm.ends_at',
                'u.name',
                'u.email',
                'u.phone',
                'd.license_number',
                'd.id as doctor_profile_id',
                'd.verification_status as doctor_verification_status',
                'm.job_title',
                'm.post',
                'sp.name as specialty',
            ]);

        $ids = $memberships->map(static fn (object $row): string => (string) ((array) $row)['id'])->all();

        if ($ids === []) {
            return [];
        }

        $roles = $this->activeGrants($providerId, 'provider_role_assignments', 'role', $ids);
        $capabilities = $this->activeGrants($providerId, 'provider_capability_assignments', 'capability', $ids);

        // The branches each member's active grants name. One list per member, empty when
        // the grant is provider-wide.
        $branches = $this->branchScopes($providerId, $ids);

        // Which doctors the centre has a service for. A visit's doctor comes from the
        // offering, so a doctor with no offering has nowhere for a visit to land - the
        // second half of "hired but not working", and the one a manager cannot see.
        $profileIds = $memberships
            ->map(static fn (object $row): ?string => ((array) $row)['doctor_profile_id'] === null ? null : (string) ((array) $row)['doctor_profile_id'])
            ->filter()
            ->values()
            ->all();

        $withOffering = $profileIds === [] ? [] : DB::table('doctor_service_branches')
            ->where('provider_id', $providerId)
            ->whereIn('doctor_profile_id', $profileIds)
            ->distinct()
            ->pluck('doctor_profile_id')
            ->map(static fn ($id): string => (string) $id)
            ->all();

        // Who holds grants written for them by name rather than taken from the job: the
        // screen says so, because those are the ones a change to the job will not touch.
        $overrides = DB::table('provider_capability_assignments')
            ->where('provider_id', $providerId)
            ->whereIn('membership_id', $ids)
            ->where('status', 'active')
            ->whereNull('revoked_at')
            ->where('source', 'override')
            ->pluck('membership_id')
            ->map(static fn ($id): string => (string) $id)
            ->all();

        return $memberships->map(function (object $row) use ($providerId, $roles, $capabilities, $branches, $overrides, $withOffering): array {
            /** @var array<string, mixed> $member */
            $member = (array) $row;
            $id = (string) $member['id'];

            return [
                'membership_id' => $id,
                'user' => [
                    'id' => (string) $member['user_id'],
                    'name' => (string) $member['name'],
                    'email' => (string) $member['email'],
                    // The number the clinic reaches them on: the row shows it beside the
                    // address, and a team list without it sends a manager to the phone book.
                    'phone' => $member['phone'] === null ? null : (string) $member['phone'],
                ],
                'license' => $member['license_number'] === null ? null : (string) $member['license_number'],
                // A doctor who cannot take a visit yet, and what is missing. Said on the
                // row rather than discovered at the first patient: hired is not working.
                'can_take_visits' => $this->canTakeVisits($member, $withOffering),
                'needs' => $this->doctorNeeds($member, $withOffering),
                'readiness' => $this->readinessSentence($member, $withOffering),
                // The doctor's own row, so the clinic can open their week from the team list.
                'doctor_profile_id' => $member['doctor_profile_id'] === null ? null : (string) $member['doctor_profile_id'],
                'job_title' => $member['job_title'] === null ? null : (string) $member['job_title'],
                // The post, not the role: the desk and the call centre are two rows on
                // the screen and two sets of grants, and one role underneath both.
                'post' => $this->postOf($member, $roles[$id][0] ?? ''),
                'specialty' => $member['specialty'] === null ? null : (string) $member['specialty'],
                // The face, from the same place the catalogue reads a doctor's: a member
                // list without it drew initials where a photograph exists. Everybody who
                // is not a doctor keeps their picture on the account, which the account's
                // own route answers only for the account itself - so the list points at
                // the member's face, which this centre's staff may read.
                'photo_url' => $member['doctor_profile_id'] === null
                    ? MemberPhoto::urlFor($providerId, $id, (string) $member['user_id'])
                    : DoctorPhoto::urlFor((string) $member['doctor_profile_id']),
                'status' => (string) $member['status'],
                // Where the member works. No branch rows at all is the whole centre,
                // which is what a hire wrote before branches existed.
                'branch_ids' => $branches[$id] ?? [],
                // A member at two branches holds the same role and the same capability
                // twice, once per branch: the screen lists each of them once.
                'roles' => array_values(array_unique($roles[$id] ?? [])),
                'capabilities' => array_values(array_unique($capabilities[$id] ?? [])),
                'capabilities_overridden' => in_array($id, $overrides, true),
                'starts_at' => $member['starts_at'],
                'ends_at' => $member['ends_at'],
            ];
        })->all();
    }

    /**
     * @param  array<string, mixed>  $member
     * @param  array<int, string>  $withOffering
     * @return array<int, string>
     */
    private function doctorNeeds(array $member, array $withOffering): array
    {
        if (($member['doctor_profile_id'] ?? null) === null) {
            return [];
        }

        $needs = [];

        if (($member['license_number'] ?? null) === null || (string) $member['license_number'] === '') {
            $needs[] = 'license';
        }

        if (! in_array((string) $member['doctor_profile_id'], $withOffering, true)) {
            $needs[] = 'offering';
        }

        return $needs;
    }

    /**
     * @param  array<string, mixed>  $member
     * @param  array<int, string>  $withOffering
     */
    private function canTakeVisits(array $member, array $withOffering): ?bool
    {
        if (($member['doctor_profile_id'] ?? null) === null) {
            return null;
        }

        return $this->doctorNeeds($member, $withOffering) === [];
    }

    /**
     * @param  array<string, mixed>  $member
     * @param  array<int, string>  $withOffering
     */
    private function readinessSentence(array $member, array $withOffering): ?string
    {
        if (($member['doctor_profile_id'] ?? null) === null) {
            return null;
        }

        $needs = $this->doctorNeeds($member, $withOffering);

        if ($needs === []) {
            return (string) __('app.team.doctor_ready');
        }

        if (count($needs) === 2) {
            return (string) __('app.team.doctor_needs_license_and_offering');
        }

        return (string) __('app.team.'.($needs[0] === 'license' ? 'doctor_needs_license' : 'doctor_needs_offering'));
    }

    /**
     * @param  array{email?: string|null, user_id?: string|null, name?: string|null, password?: string|null, phone?: string|null, role: string, job_title?: string|null, preset?: string|null, capabilities?: array<int, string>, branch_id?: string|null, confirm_link?: bool|null, specialty_id?: string|null}  $attributes
     * @return array<string, mixed>
     */
    public function add(string $providerId, string $actorId, array $attributes): array
    {
        $branchId = $this->resolveBranch($providerId, $attributes['branch_id'] ?? null);
        $role = $attributes['role'];

        // The job title is what the clinic calls the post - reception, call centre, or a
        // name of its own. The role stays one: what a person may do is the role's, and
        // the title only says what they are called.
        // The post the hire is for: the role says what the system lets them do, the post
        // says which of the two booking jobs they were hired into, and it is the post
        // whose grants they take.
        $post = $this->postFor($role, $attributes['preset'] ?? null, (string) ($attributes['job_title'] ?? ''));

        // A branch manager without a branch would be a centre manager by accident: the
        // grant lands provider-wide, which is the one thing this role is not.
        if ($post === 'branch_manager' && $branchId === null) {
            throw new StaffRefused('branch_manager_needs_branch', 422, 'مدير الفرع يُعيَّن على فرع واحد، فاختر الفرع.');
        }

        // A manager of one branch hires into that branch. Naming another one is refused
        // rather than silently rewritten, because a hire that lands somewhere other than
        // where it was asked for is a person given the wrong door.
        $scope = $this->staffBranchScope($providerId, $actorId);

        if ($scope !== null) {
            if ($branchId !== null && $branchId !== $scope) {
                throw new StaffRefused('branch_scope_forbidden', 403, 'لا تدعو أحدًا إلى فرع ليس فرعك.');
            }

            $branchId = $scope;
        }

        $jobTitle = $role === 'booking_employee'
            ? trim((string) ($attributes['job_title'] ?? ''))
            : '';

        if ($role === 'booking_employee' && $jobTitle === '') {
            $jobTitle = self::POST_TITLES[$post];
        }
        // The role's defaults are the supervisor's to hand out: a delegate holding only
        // the `staff` capability hires the person, and the supervisor who delegated adds
        // the grants. Applying the defaults for the delegate too would hand them
        // authority the delegation never gave.
        $isSupervisor = (new ProviderAccess($actorId))->hasRole($providerId, 'provider_supervisor');

        // A caller that names no grants means "the job's own": the set the clinic stored
        // for that role, and the code's defaults only while it has stored none. Grants
        // written here are the job's, so a later change to the job reaches them.
        // A preset is the manager's shorthand for the grants a post carries: it fills
        // the list as if they had ticked it, and the grants below are still the rule.
        $preset = $attributes['preset'] ?? null;
        $named = $attributes['capabilities'] ?? (is_string($preset) && isset(self::PRESETS[$preset]) ? self::PRESETS[$preset] : null);

        $capabilities = array_values(array_unique(
            $named ?? ($isSupervisor ? $this->defaultsFor($providerId, $post) : [])
        ));

        $source = $named === null ? 'role_default' : 'override';

        // What the caller may grant is decided before anything is written, and the
        // account the grant would land on is created inside the same transaction: a
        // delegate who may not grant this role cannot create the account that holds it,
        // and a refused membership leaves no account behind.
        $this->assertActorMayGrant($providerId, $actorId, $role, $capabilities);

        // Whether this request names the account it attaches, or is only an address that
        // happens to match one.
        $address = Str::lower(trim((string) ($attributes['email'] ?? '')));
        $addressHasAccount = $address !== ''
            && DB::table('users')->where('email', $address)->exists();
        $linksExplicitly = isset($attributes['user_id']) || ! empty($attributes['confirm_link']);

        // A delegate attaches an account that already exists. Only a supervisor may
        // bring a new account into being, because the password of a new account is
        // typed by the person creating it - which would let a delegate mint a login of
        // their own and hand it authority.
        if (! $isSupervisor && $this->wouldCreateAccount($attributes)) {
            throw new StaffRefused('supervisor_required', 403);
        }

        // And nobody hands out authority they do not hold: a delegate may pass on only
        // what they themselves have. The centre's owner is the one exception.
        $this->assertCapabilitiesHeld($providerId, $actorId, $capabilities);

        $membershipId = DB::transaction(function () use ($providerId, $actorId, $attributes, $branchId, $role, $post, $capabilities, $addressHasAccount, $linksExplicitly, $jobTitle, $source): string {
            $userId = $this->resolveOrCreateUser($attributes);

            // Nobody grants themselves anything, including by pointing a grant at the
            // account they are already signed in as.
            if ($userId === $actorId) {
                throw new StaffRefused('self_change', 403);
            }

            // The administration registers people; it does not attach them. An address
            // that already carries an account is somebody's login, so the hire stops
            // here and says so rather than reusing a stranger's account.
            if ($addressHasAccount && ! $linksExplicitly) {
                throw new StaffRefused('email_taken', 409);
            }

            $existing = DB::table('provider_memberships')
                ->where('provider_id', $providerId)
                ->where('user_id', $userId)
                ->lockForUpdate()
                ->first();

            if ($existing !== null) {
                throw new StaffRefused('membership_exists', 409);
            }

            $membershipId = (string) Str::uuid();
            $now = now();

            DB::table('provider_memberships')->insert([
                'id' => $membershipId,
                'provider_id' => $providerId,
                'user_id' => $userId,
                'status' => 'active',
                'job_title' => $jobTitle === '' ? null : $jobTitle,
                'post' => $post,
                'starts_at' => $now,
                'invited_by_user_id' => $actorId,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $this->grantRole($providerId, $membershipId, $role, $branchId, $actorId);
            $this->grantCapabilities($providerId, $membershipId, $capabilities, $branchId, $actorId, $source);

            if ($role === 'doctor') {
                $this->recordAffiliation($providerId, $userId, $branchId);
            }

            return $membershipId;
        });

        return $this->member($providerId, $membershipId);
    }

    /**
     * Replaces the role and the capability set. A role the member already holds is
     * reactivated in place: the schema's unique key covers revoked rows too, so a
     * re-grant updates rather than inserts.
     *
     * @param  array{role?: string|null, capabilities?: array<int, string>|null, name?: string|null, email?: string|null, license?: string|null}  $attributes
     * @return array<string, mixed>
     */
    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    public function update(string $providerId, string $membershipId, string $actorId, array $attributes): array
    {
        DB::transaction(function () use ($providerId, $membershipId, $actorId, $attributes): void {
            $membership = $this->lockedMembership($providerId, $membershipId);
            $isSelf = (string) $membership['user_id'] === $actorId;

            // The replacement set is written at the scope the member's grants already
            // live on. Writing it provider-wide when the hire wrote it at a branch is how
            // the same grant ended up stored twice, and how a branch hire quietly became
            // provider-wide on their first edit.
            // Every scope the member's grants live on. A member who works at two
            // branches holds two sets of rows, and an edit has to reach both: writing the
            // replacement at one scope would either widen the member to the whole centre
            // or leave the second branch holding the old set.
            $scopeKeys = $this->grantScopeKeys($providerId, $membershipId);
            $singleScope = count($scopeKeys) === 1;
            $scopeBranchId = $this->grantScopeFor($providerId, $membershipId);
            $scopeKey = $scopeKeys[0];

            $namedPost = $attributes['post'] ?? null;

            // The post decides the role: a manager who picks the call centre has picked
            // a job, and the role underneath it follows.
            $role = $attributes['role'] ?? (is_string($namedPost) && isset(self::POSTS[$namedPost]) ? self::POSTS[$namedPost] : null);
            $capabilities = $attributes['capabilities'] ?? null;

            // A post that changes and names no grants takes the new job's own set. The
            // post is the job: moving somebody to the phone line and leaving them the
            // desk's powers is how a call-centre member kept check-in and the queue. A
            // request that names a list is a deliberate per-member set, and is left alone;
            // so is a save that names the post the member already holds, which is the
            // screen echoing what it read rather than a change of job.
            $postChanges = is_string($namedPost)
                && isset(self::POSTS[$namedPost])
                && $namedPost !== ($membership['post'] ?? null);

            if ($capabilities === null && $postChanges) {
                $capabilities = $this->defaultsFor($providerId, (string) $namedPost);
            }

            // A manager edits himself like anyone else: he is the top of the product, and
            // telling him to ask another manager named somebody who does not exist. Two
            // things still hold. He cannot give himself a grant he does not already hold -
            // that is assertCapabilitiesHeld, which runs for every actor. And he cannot
            // take his own last capability away: the console would close behind him and
            // nobody above him could reopen it.
            if ($isSelf && $capabilities === []) {
                throw new StaffRefused('self_lockout', 422);
            }

            $this->assertActorMayGrant($providerId, $actorId, $role, $capabilities ?? []);
            $this->assertCapabilitiesHeld($providerId, $actorId, $capabilities ?? []);
            $this->assertActorMayTouchTarget($providerId, $actorId, $membershipId);

            if ($role !== null && $role !== 'provider_supervisor') {
                $this->assertAnotherSupervisorRemains($providerId, $membershipId);
            }

            if ($role !== null) {
                DB::table('provider_role_assignments')
                    ->where('provider_id', $providerId)
                    ->where('membership_id', $membershipId)
                    ->where('status', 'active')
                    ->where('role', '<>', $role)
                    ->update(['status' => 'revoked', 'revoked_at' => now(), 'updated_at' => now()]);

                // The same role stored at another scope is a copy, and the member's own
                // row would list it twice - but only for a member who works in one place.
                // A member at several branches holds one row per branch on purpose.
                if ($singleScope) {
                    DB::table('provider_role_assignments')
                        ->where('provider_id', $providerId)
                        ->where('membership_id', $membershipId)
                        ->where('status', 'active')
                        ->where('branch_scope_key', '<>', $scopeKey)
                        ->update(['status' => 'revoked', 'revoked_at' => now(), 'updated_at' => now()]);
                }

                foreach ($scopeKeys as $oneScope) {
                    $this->grantRole(
                        $providerId,
                        $membershipId,
                        $role,
                        $oneScope === self::PROVIDER_WIDE ? null : $oneScope,
                        $actorId,
                    );
                }

                // A role change carries its post: the two booking posts share a role, so
                // one of them keeps the post it already had, and everybody else takes the
                // post the new role means.
                $post = is_string($namedPost) && isset(self::POSTS[$namedPost])
                    ? $namedPost
                    : ($role === 'booking_employee' && ($membership['post'] ?? null) === 'call_center'
                        ? 'call_center'
                        : $this->postFor($role, null, (string) ($membership['job_title'] ?? '')));

                DB::table('provider_memberships')
                    ->where('id', $membershipId)
                    ->update(['post' => $post, 'updated_at' => now()]);

                if ($role === 'doctor') {
                    $this->recordAffiliation($providerId, (string) $membership['user_id'], null);
                }
            }

            // The clinic's own speciality, on the affiliation the catalogue reads. It is
            // the doctor's field, not the membership's, so it is written where the doctor
            // is filed rather than on the member row.
            if (array_key_exists('specialty_id', $attributes)) {
                $profileId = DB::table('doctor_profiles')
                    ->where('user_id', (string) $membership['user_id'])
                    ->value('id');

                if (is_string($profileId)) {
                    DB::table('doctor_affiliations')
                        ->where('provider_id', $providerId)
                        ->where('doctor_profile_id', $profileId)
                        ->update([
                            'specialty_id' => $attributes['specialty_id'] === null ? null : (string) $attributes['specialty_id'],
                            'updated_at' => now(),
                        ]);
                }
            }

            $profile = array_intersect_key($attributes, array_flip(['name', 'email', 'license']));

            if ($profile !== []) {
                $this->updateProfile((string) $membership['user_id'], $profile);
            }

            if (array_key_exists('phone', $attributes)) {
                $this->changePhone((string) $membership['user_id'], (string) $attributes['phone']);
            }

            if ($capabilities !== null) {
                DB::table('provider_capability_assignments')
                    ->where('provider_id', $providerId)
                    ->where('membership_id', $membershipId)
                    ->where('status', 'active')
                    ->when(
                        $capabilities !== [],
                        static fn (Builder $query): Builder => $query->whereNotIn('capability', $capabilities)
                    )
                    ->update(['status' => 'revoked', 'revoked_at' => now(), 'updated_at' => now()]);

                // A capability kept in the list but stored at another scope is the same
                // grant twice: the edit keeps the member's own scope and drops the copy.
                // Several branches is not a copy - those rows stay.
                if ($singleScope) {
                    DB::table('provider_capability_assignments')
                        ->where('provider_id', $providerId)
                        ->where('membership_id', $membershipId)
                        ->where('status', 'active')
                        ->where('branch_scope_key', '<>', $scopeKey)
                        ->update(['status' => 'revoked', 'revoked_at' => now(), 'updated_at' => now()]);
                }

                // A set derived from the post is the job's own, so a later change to the
                // job reaches it; a set the request named is this person's alone.
                $source = ($attributes['capabilities'] ?? null) === null && $postChanges
                    ? 'role_default'
                    : 'override';

                foreach ($scopeKeys as $oneScope) {
                    $this->grantCapabilities(
                        $providerId,
                        $membershipId,
                        $capabilities,
                        $oneScope === self::PROVIDER_WIDE ? null : $oneScope,
                        $actorId,
                        $source,
                    );
                }
            }
        });

        return $this->member($providerId, $membershipId);
    }

    /**
     * One capability set, written onto every member who holds a role.
     *
     * The clinic decides once what a job may open - reception, the call centre, the
     * accountant - and everyone in that job inherits it. A single member's grants stay
     * the one exception, edited on that member alone. Two rows are never touched: the
     * caller's own, because nobody grants themselves anything, and a supervisor's,
     * because the role holds every capability by definition and stripping it would lock
     * the person who wrote the change out of their own centre.
     *
     * @param  array<int, string>  $capabilities
     * @return array{role: string, updated: int, overridden: int, skipped: int}
     */
    public function setRoleCapabilities(string $providerId, string $post, string $actorId, array $capabilities): array
    {
        if (! isset(self::POSTS[$post])) {
            throw new StaffRefused('post_not_found', 404);
        }

        if ($post === 'supervisor') {
            throw new StaffRefused('supervisor_holds_every_capability', 422);
        }

        // A job's set is written for every member of that post across the centre, which
        // is wider than one branch: the branch manager edits his own members, one by one.
        if ($this->staffBranchScope($providerId, $actorId) !== null) {
            throw new StaffRefused('branch_scope_forbidden', 403, 'صلاحيات الوظائف لكل المركز، وليست من صلاحيات مدير الفرع.');
        }

        // The job's set is the member's set, written for everyone in it at once, so the
        // same rule holds here: a delegate hands out only what it holds, and the job is
        // not a way around that.
        $this->assertCapabilitiesHeld($providerId, $actorId, $capabilities);

        $role = self::POSTS[$post];

        // The post, not the role: the desk's set must not reach the call centre.
        $members = DB::table('provider_memberships as m')
            ->where('m.provider_id', $providerId)
            ->where('m.post', $post)
            ->where('m.status', 'active')
            ->get(['m.id as membership_id', 'm.user_id']);

        $updated = 0;
        $overridden = 0;
        $skipped = 0;

        DB::transaction(function () use ($providerId, $post, $role, $actorId, $capabilities, $members, &$updated, &$overridden, &$skipped): void {
            DB::table('provider_role_capabilities')
                ->where('provider_id', $providerId)
                ->where('post', $post)
                ->delete();

            $now = now();

            foreach ($capabilities as $capability) {
                DB::table('provider_role_capabilities')->insert([
                    'id' => (string) Str::uuid(),
                    'provider_id' => $providerId,
                    'role' => $role,
                    'post' => $post,
                    'capability' => $capability,
                    'granted_by_user_id' => $actorId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            foreach ($members as $member) {
                $membershipId = (string) $member->membership_id;

                // Nobody grants themselves anything, including by rewriting their own job.
                if ((string) $member->user_id === $actorId) {
                    $skipped++;

                    continue;
                }

                $hasOverride = DB::table('provider_capability_assignments')
                    ->where('provider_id', $providerId)
                    ->where('membership_id', $membershipId)
                    ->where('status', 'active')
                    ->whereNull('revoked_at')
                    ->where('source', 'override')
                    ->exists();

                // A grant written for this person by name is theirs: the job does not
                // reach it, and the screen says it is overridden.
                if ($hasOverride) {
                    $overridden++;

                    continue;
                }

                DB::table('provider_capability_assignments')
                    ->where('provider_id', $providerId)
                    ->where('membership_id', $membershipId)
                    ->where('status', 'active')
                    ->where('source', 'role_default')
                    ->update(['status' => 'revoked', 'revoked_at' => $now, 'updated_at' => $now]);

                $this->grantCapabilities($providerId, $membershipId, $capabilities, null, $actorId, 'role_default');
                $updated++;
            }
        });

        app(AccessCache::class)->flush();

        return ['post' => $post, 'role' => $role, 'updated' => $updated, 'overridden' => $overridden, 'skipped' => $skipped];
    }

    /**
     * What the clinic stored for a job, and the code's own defaults until it has.
     *
     * @return array<int, string>
     */
    public function defaultsFor(string $providerId, string $post): array
    {
        $stored = DB::table('provider_role_capabilities')
            ->where('provider_id', $providerId)
            ->where('post', $post)
            ->orderBy('capability')
            ->pluck('capability')
            ->all();

        if ($stored !== []) {
            return array_map(static fn ($value): string => (string) $value, $stored);
        }

        return self::POST_CAPABILITIES[$post] ?? [];
    }

    /**
     * Every job and what it may open, as the screen that edits them reads it.
     *
     * @return array<string, array<int, string>>
     */
    public function roleDefaults(string $providerId): array
    {
        $stored = DB::table('provider_role_capabilities')
            ->where('provider_id', $providerId)
            ->orderBy('capability')
            ->get(['post', 'capability']);

        $map = [];

        foreach ($stored as $row) {
            $map[(string) $row->post][] = (string) $row->capability;
        }

        $answer = [];

        // Every post is listed, in the order a centre hires them, so the screen that
        // edits them shows the desk and the call centre as the two jobs they are.
        foreach (self::POSTS as $post => $role) {
            $answer[$post] = $map[$post] ?? self::POST_CAPABILITIES[$post];
        }

        return $answer;
    }

    /**
     * The post a member holds: the column the migration wrote, or - for a row that
     * somehow arrived without one - the post their role and title describe.
     *
     * @param  array<string, mixed>  $member
     */
    private function postOf(array $member, string $role): string
    {
        $post = $member['post'] ?? null;

        if (is_string($post) && isset(self::POSTS[$post])) {
            return $post;
        }

        return $this->postFor($role, null, (string) ($member['job_title'] ?? ''));
    }

    /** The post a hire is for, from the role, the preset the screen sent and the title. */
    private function postFor(string $role, ?string $preset, string $jobTitle): string
    {
        if ($role === 'booking_employee') {
            if ($preset === 'reception' || $preset === 'call_center') {
                return $preset;
            }

            $title = trim($jobTitle);

            if ($title !== '' && (str_contains($title, 'كول') || stripos($title, 'call') !== false)) {
                return 'call_center';
            }

            return 'reception';
        }

        return match ($role) {
            'provider_supervisor' => 'supervisor',
            'doctor' => 'doctor',
            'accountant' => 'accountant',
            'branch_manager' => 'branch_manager',
            default => 'reception',
        };
    }

    /**
     * The three fields a manager corrects on a person: the name the clinic calls them,
     * the address they sign in with, and the syndicate number that makes a doctor one.
     *
     * An address is unique across accounts, so moving onto a used one is refused rather
     * than merged: two people signing in as one account is not an edit. The syndicate
     * number is only meaningful for someone who has a doctor profile, so correcting it on
     * anyone else is refused instead of silently stored nowhere.
     *
     * @param  array{name?: string|null, email?: string|null, license?: string|null}  $profile
     */
    private function updateProfile(string $userId, array $profile): void
    {
        $update = [];

        $name = isset($profile['name']) ? trim((string) $profile['name']) : null;

        if ($name !== null && $name !== '') {
            $update['name'] = $name;
        }

        $email = isset($profile['email']) ? Str::lower(trim((string) $profile['email'])) : null;

        if ($email !== null && $email !== '') {
            $taken = DB::table('users')
                ->where('email', $email)
                ->where('id', '<>', $userId)
                ->exists();

            if ($taken) {
                throw new StaffRefused('email_taken', 409);
            }

            $update['email'] = $email;
        }

        if ($update !== []) {
            $update['updated_at'] = now();

            DB::table('users')->where('id', $userId)->update($update);
        }

        $license = isset($profile['license']) ? trim((string) $profile['license']) : null;

        if ($license === null || $license === '') {
            return;
        }

        if (DB::table('doctor_profiles')->where('user_id', $userId)->doesntExist()) {
            throw new StaffRefused('license_not_doctor', 409);
        }

        $taken = DB::table('doctor_profiles')
            ->where('license_number', $license)
            ->where('user_id', '<>', $userId)
            ->exists();

        if ($taken) {
            throw new StaffRefused('license_taken', 409);
        }

        DB::table('doctor_profiles')
            ->where('user_id', $userId)
            ->update(['license_number' => $license, 'updated_at' => now()]);
    }

    /**
     * The visits a member still has ahead of them.
     *
     * This is what a manager has to see before suspending somebody: the visits stay
     * confirmed, so the count and the dates are the decision, not a footnote.
     *
     * @return array<int, array{id: string, starts_at: string, patient: string}>
     */
    public function upcomingAppointments(string $providerId, string $membershipId): array
    {
        $userId = DB::table('provider_memberships')
            ->where('provider_id', $providerId)
            ->where('id', $membershipId)
            ->value('user_id');

        if ($userId === null) {
            throw new StaffRefused('membership_not_found', 404);
        }

        $doctorProfileId = DB::table('doctor_profiles')
            ->where('user_id', (string) $userId)
            ->value('id');

        if ($doctorProfileId === null) {
            return [];
        }

        return DB::table('appointments as a')
            ->leftJoin('patients as p', 'p.id', '=', 'a.patient_id')
            ->leftJoin('users as u', 'u.id', '=', 'p.user_id')
            ->where('a.provider_id', $providerId)
            ->where('a.doctor_profile_id', (string) $doctorProfileId)
            ->whereIn('a.status', ['pending_approval', 'awaiting_payment', 'confirmed', 'checked_in'])
            ->where('a.starts_at', '>=', now())
            ->orderBy('a.starts_at')
            ->limit(50)
            ->get(['a.id', 'a.starts_at', 'u.name as patient_name'])
            ->map(static fn (object $row): array => [
                'id' => (string) $row->id,
                'starts_at' => (string) $row->starts_at,
                'patient' => (string) ($row->patient_name ?? ''),
            ])
            ->all();
    }

    /**
     * Suspension takes effect on the next request: the membership status is what
     * ProviderAccess resolves, so the same token that worked a moment ago now gets
     * 403 without waiting for anything to expire.
     *
     * @return array<string, mixed>
     */
    public function suspend(string $providerId, string $membershipId, string $actorId): array
    {
        DB::transaction(function () use ($providerId, $membershipId, $actorId): void {
            $membership = $this->lockedMembership($providerId, $membershipId);

            if ((string) $membership['status'] === 'suspended') {
                return;
            }

            $this->assertActorMayTouchTarget($providerId, $actorId, $membershipId);

            // Suspension is a step-down, so it is allowed on your own membership
            // as long as another active supervisor remains.
            $this->assertAnotherSupervisorRemains($providerId, $membershipId);

            DB::table('provider_memberships')
                ->where('provider_id', $providerId)
                ->where('id', $membershipId)
                ->update(['status' => 'suspended', 'updated_at' => now()]);

            // A suspended doctor must stop receiving new bookings, so the offerings they
            // are sold through leave the marketplace with them. The visits already booked
            // stay confirmed: they are the clinic's to move, not to erase.
            $doctorProfileId = DB::table('doctor_profiles')
                ->where('user_id', (string) $membership['user_id'])
                ->value('id');

            if ($doctorProfileId !== null) {
                // `paused` is the schema's word for an offering that is not on sale but
                // still holds its history; `retired` would read as deleted.
                DB::table('doctor_service_branches')
                    ->where('provider_id', $providerId)
                    ->where('doctor_profile_id', (string) $doctorProfileId)
                    ->where('status', 'active')
                    ->update(['status' => 'paused', 'updated_at' => now()]);
            }

            // A suspended member's claims are patients nobody calls. The calls go back to
            // the queue - unclaimed, still محجوز - and the release is written down with
            // the person who was holding them, so the desk can see where they went.
            $held = DB::table('appointments')
                ->where('provider_id', $providerId)
                ->where('confirmation_owner_user_id', (string) $membership['user_id'])
                ->where('confirmation_state', 'booked')
                ->get(['id', 'branch_id'])
                ->all();

            foreach ($held as $visit) {
                /** @var array<string, mixed> $row */
                $row = (array) $visit;

                DB::table('appointments')
                    ->where('provider_id', $providerId)
                    ->where('id', (string) $row['id'])
                    ->update(['confirmation_owner_user_id' => null, 'updated_at' => now()]);

                (new AuditLog)->record(
                    $providerId,
                    $actorId,
                    null,
                    'appointment.claim.released_on_suspend',
                    'appointment',
                    (string) $row['id'],
                    ['confirmation_owner_user_id' => (string) $membership['user_id']],
                    ['confirmation_owner_user_id' => null],
                    $row['branch_id'] === null ? null : (string) $row['branch_id'],
                );
            }
        });

        return $this->member($providerId, $membershipId);
    }

    /**
     * A member leaves the team.
     *
     * The door closes: the membership is revoked, which is what the staff middleware, the
     * console shell and the membership list all read, so the person is out of the centre
     * and off the team list. Every grant goes with them - role and capability rows are
     * revoked, not deleted, so a re-add starts from a clean sheet without losing the record
     * of what they held.
     *
     * The calls they were holding go back to the queue: unclaimed, still محجوز, with the
     * release written down under the person who had them. Nothing of their work is
     * deleted - visits, payments and audit lines keep their name - so removing somebody
     * never rewrites the clinic's history.
     *
     * The phone is left alone on purpose. `device_tokens` is keyed by the person, not by
     * the centre, and the same token is how their own patient app reaches them; what stops
     * the centre's notifications is the revoked membership, because the centre addresses
     * its notifications to its members.
     *
     * @return array<string, mixed>
     */
    public function remove(string $providerId, string $membershipId, string $actorId): array
    {
        $before = $this->member($providerId, $membershipId);

        DB::transaction(function () use ($providerId, $membershipId, $actorId): void {
            $membership = $this->lockedMembership($providerId, $membershipId);

            if ((string) $membership['status'] === 'revoked') {
                return;
            }

            $this->assertActorMayTouchTarget($providerId, $actorId, $membershipId);
            $this->assertAnotherSupervisorRemains($providerId, $membershipId);

            $userId = (string) $membership['user_id'];
            $now = now();

            // The calls go back to the queue before the door closes, so the desk sees them
            // free the moment the team list drops the member.
            $held = DB::table('appointments')
                ->where('provider_id', $providerId)
                ->where('confirmation_owner_user_id', $userId)
                ->where('confirmation_state', 'booked')
                ->get(['id', 'branch_id'])
                ->all();

            foreach ($held as $visit) {
                /** @var array<string, mixed> $row */
                $row = (array) $visit;

                DB::table('appointments')
                    ->where('provider_id', $providerId)
                    ->where('id', (string) $row['id'])
                    ->update(['confirmation_owner_user_id' => null, 'updated_at' => $now]);

                (new AuditLog)->record(
                    $providerId,
                    $actorId,
                    null,
                    'appointment.claim.released_on_removal',
                    'appointment',
                    (string) $row['id'],
                    ['confirmation_owner_user_id' => $userId],
                    ['confirmation_owner_user_id' => null],
                    $row['branch_id'] === null ? null : (string) $row['branch_id'],
                );
            }

            DB::table('provider_memberships')
                ->where('provider_id', $providerId)
                ->where('id', $membershipId)
                ->update(['status' => 'revoked', 'updated_at' => $now]);

            DB::table('provider_role_assignments')
                ->where('provider_id', $providerId)
                ->where('membership_id', $membershipId)
                ->where('status', 'active')
                ->update(['status' => 'revoked', 'revoked_at' => $now, 'updated_at' => $now]);

            DB::table('provider_capability_assignments')
                ->where('provider_id', $providerId)
                ->where('membership_id', $membershipId)
                ->where('status', 'active')
                ->update(['status' => 'revoked', 'revoked_at' => $now, 'updated_at' => $now]);

            // A doctor's offerings leave the marketplace with him, as they do on
            // suspension. The visits already booked stay the clinic's to honour.
            $doctorProfileId = DB::table('doctor_profiles')
                ->where('user_id', $userId)
                ->value('id');

            if ($doctorProfileId !== null) {
                DB::table('doctor_service_branches')
                    ->where('provider_id', $providerId)
                    ->where('doctor_profile_id', (string) $doctorProfileId)
                    ->where('status', 'active')
                    ->update(['status' => 'paused', 'updated_at' => $now]);
            }
        });

        return ['membership_id' => $membershipId, 'status' => 'revoked'] + $before;
    }

    /**
     * @return array<string, mixed>
     */
    public function activate(string $providerId, string $membershipId, string $actorId): array
    {
        DB::transaction(function () use ($providerId, $membershipId, $actorId): void {
            $membership = $this->lockedMembership($providerId, $membershipId);

            if ((string) $membership['user_id'] === $actorId) {
                throw new StaffRefused('self_change', 403);
            }

            $this->assertActorMayTouchTarget($providerId, $actorId, $membershipId);

            $now = now();

            // The offerings a suspension took off the marketplace come back with the
            // member. Suspension stamps the rows it pauses with the moment it ran, and
            // the audit line records that same moment, so only the offerings that left
            // with this suspension return: one the doctor paused himself stays paused.
            $suspendedAt = DB::table('provider_audit_log')
                ->where('provider_id', $providerId)
                ->where('action', 'member.suspended')
                ->where('entity_type', 'provider_membership')
                ->where('entity_id', $membershipId)
                ->orderByDesc('occurred_at')
                ->value('occurred_at');

            if ($suspendedAt !== null) {
                $doctorProfileId = DB::table('doctor_profiles')
                    ->where('user_id', (string) $membership['user_id'])
                    ->value('id');

                if ($doctorProfileId !== null) {
                    $at = Carbon::parse((string) $suspendedAt);

                    DB::table('doctor_service_branches')
                        ->where('provider_id', $providerId)
                        ->where('doctor_profile_id', (string) $doctorProfileId)
                        ->where('status', 'paused')
                        ->whereBetween('updated_at', [
                            $at->copy()->subSeconds(5),
                            $at->copy()->addSeconds(5),
                        ])
                        ->update(['status' => 'active', 'updated_at' => $now]);
                }
            }

            DB::table('provider_memberships')
                ->where('provider_id', $providerId)
                ->where('id', $membershipId)
                ->update([
                    'status' => 'active',
                    'starts_at' => $membership['starts_at'] ?? $now,
                    'ends_at' => null,
                    'updated_at' => $now,
                ]);
        });

        return $this->member($providerId, $membershipId);
    }

    /**
     * A temporary password the administration hands over in person.
     *
     * The manager reads it once and the account is held to the change screen at the
     * next sign-in, exactly like a new hire, so the password that was read out loud is
     * not the one the member keeps. Tokens issued under the old password are dropped:
     * they belong to whoever held the password that just stopped working.
     *
     * The trail is written here rather than by the caller, because both doors into this
     * operation (the screen and the API) must leave the same line behind.
     *
     * @return array{temporary_password: string, member: array<string, mixed>}
     */
    public function resetPassword(string $providerId, string $membershipId, string $actorId): array
    {
        $temporary = $this->temporaryPassword();

        $userId = DB::transaction(function () use ($providerId, $membershipId, $actorId, $temporary): string {
            $membership = $this->lockedMembership($providerId, $membershipId);

            $this->assertActorMayTouchTarget($providerId, $actorId, $membershipId);

            $userId = (string) $membership['user_id'];

            DB::table('users')->where('id', $userId)->update([
                'password' => Hash::make($temporary),
                'password_change_required' => true,
                'updated_at' => now(),
            ]);

            DB::table('personal_access_tokens')->where('tokenable_id', $userId)->delete();

            return $userId;
        });

        (new AuditLog)->record(
            $providerId,
            $actorId,
            null,
            'member.password_reset',
            'provider_membership',
            $membershipId,
            [],
            ['user_id' => $userId, 'password_change_required' => true],
        );

        return [
            'temporary_password' => $temporary,
            'member' => $this->member($providerId, $membershipId),
        ];
    }

    /**
     * Twelve characters in three groups, from an alphabet with no look-alikes, so the
     * password can be read out across a desk without a second question.
     */
    private function temporaryPassword(): string
    {
        $alphabet = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $groups = [];

        for ($group = 0; $group < 3; $group++) {
            $chunk = '';

            for ($i = 0; $i < 4; $i++) {
                $chunk .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }

            $groups[] = $chunk;
        }

        return implode('-', $groups);
    }

    /**
     * @return array<string, mixed>
     */
    public function member(string $providerId, string $membershipId): array
    {
        foreach ($this->members($providerId, true) as $member) {
            if ($member['membership_id'] === $membershipId) {
                return $member;
            }
        }

        throw new StaffRefused('membership_not_found', 404);
    }

    /**
     * Whether this request would create an account rather than attach an existing one.
     *
     * @param  array{email?: string|null, user_id?: string|null, name?: string|null, password?: string|null, phone?: string|null}  $attributes
     */
    private function wouldCreateAccount(array $attributes): bool
    {
        if (isset($attributes['user_id'])) {
            return false;
        }

        $email = Str::lower(trim((string) ($attributes['email'] ?? '')));

        if ($email === '') {
            return false;
        }

        return DB::table('users')->where('email', $email)->doesntExist();
    }

    /**
     * The account a membership is written for: one that already exists, or one this
     * call creates with the name and the temporary password the manager supplied.
     *
     * A manager hiring a receptionist or a doctor usually has no account to point at,
     * so the address alone is enough when a name and a password come with it. The
     * account is written with `password_change_required`, which holds it to the one
     * screen that replaces that password: the manager knows it, and must not keep
     * knowing it. Nothing here can grant platform authority - only a membership and
     * its role are written.
     *
     * @param  array{email?: string|null, user_id?: string|null, name?: string|null, password?: string|null, phone?: string|null}  $attributes
     */
    private function resolveOrCreateUser(array $attributes): string
    {
        if (isset($attributes['user_id'])) {
            $id = DB::table('users')->where('id', (string) $attributes['user_id'])->value('id');

            if ($id === null) {
                throw new StaffRefused('user_not_found', 404);
            }

            return (string) $id;
        }

        $email = Str::lower(trim((string) ($attributes['email'] ?? '')));
        $existing = DB::table('users')->where('email', $email)->value('id');

        if ($existing !== null) {
            return (string) $existing;
        }

        $name = trim((string) ($attributes['name'] ?? ''));
        $password = (string) ($attributes['password'] ?? '');

        // An address nobody holds is a new account only when the caller brings the
        // name and the password that will carry it. Without them the address still
        // resolves to nothing, and the invitation layer that would have carried it
        // does not exist yet.
        if ($name === '' || $password === '') {
            throw new StaffRefused('user_not_found', 404);
        }

        $id = (string) Str::uuid();
        $now = now();

        // The number rides on the account unproved: the member proves it on the first
        // sign-in, which is what `phone_verified_at` records.
        $phone = $attributes['phone'] ?? null;

        try {
            DB::table('users')->insert([
                'id' => $id,
                'name' => $name,
                'email' => $email,
                'phone' => $phone,
                'password' => Hash::make($password),
                'account_status' => 'active',
                'password_change_required' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        } catch (QueryException) {
            // Two managers created the same address at once; the unique key refused
            // the second write, and the second caller is told to look again rather
            // than being handed somebody else's account silently.
            throw new StaffRefused('email_taken', 409);
        }

        return $id;
    }

    /**
     * A new number for a member's own account.
     *
     * This is account recovery, not routine editing: the employee lost the phone and
     * cannot sign in, so a manager changes the number. It is written on the same user
     * row, so their visits, medical file links and history stay attached and no second
     * account is made. The old number leaves the row in the same statement that writes
     * the new one, so it stops being a way in - and stops receiving codes - the moment
     * this commits. The new number rides unproved: `phone_verified_at` is cleared
     * because nobody has proved this one yet.
     */
    private function changePhone(string $userId, string $phone): void
    {
        $taken = DB::table('users')
            ->where('phone', $phone)
            ->where('id', '<>', $userId)
            ->exists();

        if ($taken) {
            throw new StaffRefused('phone_taken', 409, (string) __('app.staff.phone_taken'));
        }

        try {
            DB::table('users')->where('id', $userId)->update([
                'phone' => $phone,
                'phone_verified_at' => null,
                'updated_at' => now(),
            ]);
        } catch (QueryException) {
            // Two managers handed out the same number at once: the unique key refused
            // the second write, and the second manager is told what to do about it.
            throw new StaffRefused('phone_taken', 409, (string) __('app.staff.phone_taken'));
        }
    }

    private function resolveBranch(string $providerId, ?string $branchId): ?string
    {
        if ($branchId === null) {
            return null;
        }

        $exists = DB::table('branches')
            ->where('provider_id', $providerId)
            ->where('id', $branchId)
            ->exists();

        if ($exists === false) {
            throw new StaffRefused('branch_not_found', 404);
        }

        return $branchId;
    }

    /**
     * @return array<string, mixed>
     */
    private function lockedMembership(string $providerId, string $membershipId): array
    {
        $membership = DB::table('provider_memberships')
            ->where('provider_id', $providerId)
            ->where('id', $membershipId)
            ->lockForUpdate()
            ->first();

        if ($membership === null) {
            throw new StaffRefused('membership_not_found', 404);
        }

        /** @var array<string, mixed> $row */
        $row = (array) $membership;

        return $row;
    }

    /**
     * Refuses the change when this membership is the provider's only active
     * supervisor. Called inside the transaction, after the row is locked, so two
     * concurrent demotions cannot both see a second supervisor.
     */
    private function assertAnotherSupervisorRemains(string $providerId, string $membershipId): void
    {
        $others = DB::table('provider_role_assignments as r')
            ->join('provider_memberships as m', function ($join): void {
                $join->on('m.id', '=', 'r.membership_id')->on('m.provider_id', '=', 'r.provider_id');
            })
            ->where('r.provider_id', $providerId)
            ->where('r.role', 'provider_supervisor')
            ->where('r.status', 'active')
            ->whereNull('r.revoked_at')
            ->where('m.status', 'active')
            ->where('r.membership_id', '<>', $membershipId)
            ->lockForUpdate()
            ->count();

        if ($others === 0) {
            throw new StaffRefused('last_supervisor', 409);
        }
    }

    /**
     * The branch a member's grants live on, and null for a provider-wide member.
     *
     * A hire writes its grants at the branch it hired into; an edit has to write the
     * replacement set at that same scope. The unique key is per scope, so writing the
     * same grant provider-wide next to a branch-scoped copy is legal, is stored twice,
     * and reaches the screen twice.
     *
     * A member belongs to one branch: the hire writes every grant at the branch it hired
     * into. So one distinct branch among the rows is the member's scope, even when a
     * stray provider-wide copy sits beside it - keeping that copy would quietly widen a
     * branch hire to every branch. Only a member with no branch at all is provider-wide.
     */
    /**
     * Every scope the member's active grants live on, as branch scope keys. A member with
     * no branch row is provider-wide, which is the one key that means the whole centre.
     *
     * @return array<int, string>
     */
    private function grantScopeKeys(string $providerId, string $membershipId): array
    {
        $keys = DB::table('provider_role_assignments')
            ->where('provider_id', $providerId)
            ->where('membership_id', $membershipId)
            ->where('status', 'active')
            ->whereNull('revoked_at')
            ->pluck('branch_scope_key')
            ->map(static fn ($key): string => (string) $key)
            ->unique()
            ->values()
            ->all();

        if ($keys === []) {
            $keys = DB::table('provider_capability_assignments')
                ->where('provider_id', $providerId)
                ->where('membership_id', $membershipId)
                ->where('status', 'active')
                ->whereNull('revoked_at')
                ->pluck('branch_scope_key')
                ->map(static fn ($key): string => (string) $key)
                ->unique()
                ->values()
                ->all();
        }

        return $keys === [] ? [self::PROVIDER_WIDE] : array_values(array_unique($keys));
    }

    private function grantScopeFor(string $providerId, string $membershipId): ?string
    {
        $branches = DB::table('provider_role_assignments')
            ->where('provider_id', $providerId)
            ->where('membership_id', $membershipId)
            ->where('status', 'active')
            ->whereNull('revoked_at')
            ->whereNotNull('branch_id')
            ->pluck('branch_id')
            ->map(static fn ($branch): string => (string) $branch)
            ->unique()
            ->values()
            ->all();

        return count($branches) === 1 ? $branches[0] : null;
    }

    /**
     * Nobody hands out authority they do not hold - except the centre's owner.
     *
     * The provider-wide supervisor is the root of trust in his own centre: he hires
     * the doctor who practises, so he has to be able to grant the clinical capability
     * he does not hold himself. Withholding that one from him while letting him grant
     * `staff` was inconsistent, and it made a centre unable to staff a doctor with
     * clinical access at all.
     *
     * A delegate - anybody who is not a provider-wide supervisor - still passes on
     * only what they themselves hold, so a mid-level employee cannot escalate. The
     * rule is asked on both write paths, the hire and the edit, so neither is a way
     * around it.
     *
     * @param  array<int, string>  $capabilities
     */
    private function assertCapabilitiesHeld(string $providerId, string $actorId, array $capabilities): void
    {
        if ($capabilities === []) {
            return;
        }

        $access = new ProviderAccess($actorId);

        if ($access->hasRole($providerId, 'provider_supervisor')) {
            return;
        }

        // A manager of one branch holds his grants on that branch, so asking for them
        // provider-wide would refuse him the very grants he is passing on.
        $scope = $this->staffBranchScope($providerId, $actorId);

        foreach ($capabilities as $capability) {
            if (! $access->hasCapability($providerId, $capability, $scope)) {
                throw new StaffRefused('capability_not_held', 403);
            }
        }
    }

    /**
     * A delegate holding only the `staff` capability manages people; it does not
     * hand out the supervisor role or the `staff` capability itself, because either
     * one would widen the delegate's own authority.
     *
     * @param  array<int, string>  $capabilities
     */
    private function assertActorMayGrant(string $providerId, string $actorId, ?string $role, array $capabilities): void
    {
        if ($role !== 'provider_supervisor' && in_array('staff', $capabilities, true) === false) {
            return;
        }

        $isSupervisor = (new ProviderAccess($actorId))->hasRole($providerId, 'provider_supervisor');

        if ($isSupervisor === false) {
            throw new StaffRefused('supervisor_required', 403);
        }
    }

    /**
     * A delegate holding only the `staff` capability manages the team, not the
     * supervisor who delegated to them: demoting, suspending or reactivating an
     * administrator needs an administrator.
     */
    private function assertActorMayTouchTarget(string $providerId, string $actorId, string $membershipId): void
    {
        if ((new ProviderAccess($actorId))->hasRole($providerId, 'provider_supervisor')) {
            return;
        }

        $targetIsSupervisor = DB::table('provider_role_assignments')
            ->where('provider_id', $providerId)
            ->where('membership_id', $membershipId)
            ->where('role', 'provider_supervisor')
            ->where('status', 'active')
            ->whereNull('revoked_at')
            ->exists();

        if ($targetIsSupervisor) {
            throw new StaffRefused('supervisor_required', 403);
        }

        $this->assertTargetWithinScope($providerId, $actorId, $membershipId);
    }

    /**
     * The branch a member manages, or null when they manage the whole centre.
     *
     * Read from the `staff` grant, which is written on a branch when the manager is hired
     * for one: a grant with no branch is the centre's team, and a grant on a branch is
     * that branch's team and no other.
     */
    private function staffBranchScope(string $providerId, string $actorId): ?string
    {
        if ((new ProviderAccess($actorId))->hasRole($providerId, 'provider_supervisor')) {
            return null;
        }

        $branchId = DB::table('provider_capability_assignments as c')
            ->join('provider_memberships as m', 'm.id', '=', 'c.membership_id')
            ->where('c.provider_id', $providerId)
            ->where('m.provider_id', $providerId)
            ->where('m.user_id', $actorId)
            ->where('m.status', 'active')
            ->where('c.capability', 'staff')
            ->where('c.status', 'active')
            ->whereNull('c.revoked_at')
            ->whereNotNull('c.branch_id')
            ->value('c.branch_id');

        return is_string($branchId) && $branchId !== '' ? $branchId : null;
    }

    /**
     * A manager of one branch touches the team of that branch, never another's.
     *
     * Membership is the centre's; where a member works is the grants. So the test is
     * whether the member holds anything in the manager's branch at all - a post, a grant,
     * a scoped row - and a member whose grants all sit in another branch is out of reach.
     */
    private function assertTargetWithinScope(string $providerId, string $actorId, string $membershipId): void
    {
        $scope = $this->staffBranchScope($providerId, $actorId);

        if ($scope === null) {
            return;
        }

        $inScope = DB::table('provider_capability_assignments')
            ->where('provider_id', $providerId)
            ->where('membership_id', $membershipId)
            ->where('branch_id', $scope)
            ->exists()
            || DB::table('provider_role_assignments')
                ->where('provider_id', $providerId)
                ->where('membership_id', $membershipId)
                ->where('branch_id', $scope)
                ->exists();

        if (! $inScope) {
            throw new StaffRefused('branch_scope_forbidden', 403, 'هذا العضو ليس في فرعك.');
        }
    }

    /**
     * Adding a doctor is what makes the doctor the provider's doctor.
     *
     * `doctor_affiliations` is the documented link between a doctor and a provider, and
     * an offering may only be built for an affiliated doctor, so the row is written here,
     * in the same transaction as the membership that justifies it.
     */
    private function recordAffiliation(string $providerId, string $userId, ?string $branchId): void
    {
        $doctorProfileId = DB::table('doctor_profiles')->where('user_id', $userId)->value('id');

        if (! is_string($doctorProfileId)) {
            return;
        }

        $existing = DB::table('doctor_affiliations')
            ->where('provider_id', $providerId)
            ->where('doctor_profile_id', $doctorProfileId)
            ->value('id');

        $now = now();

        if (is_string($existing)) {
            DB::table('doctor_affiliations')
                ->where('provider_id', $providerId)
                ->where('id', $existing)
                ->update([
                    'branch_id' => $branchId,
                    'status' => 'active',
                    'verification_status' => 'verified',
                    'starts_at' => $now,
                    'ends_at' => null,
                    'updated_at' => $now,
                ]);

            return;
        }

        DB::table('doctor_affiliations')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $providerId,
            'doctor_profile_id' => $doctorProfileId,
            'branch_id' => $branchId,
            'status' => 'active',
            'verification_status' => 'verified',
            'starts_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    /**
     * What a supervisor's role carries, provider-wide.
     *
     * The same list onboarding writes when a centre is created, and the same list the
     * backfill migrations wrote - kept here so a supervisor made later, by an edit or an
     * invite, is not a supervisor with no buttons.
     *
     * @var array<int, string>
     */
    private const SUPERVISOR_CAPABILITIES = ['booking', 'operations', 'finance', 'collection', 'reports', 'staff'];

    private function grantRole(string $providerId, string $membershipId, string $role, ?string $branchId, string $actorId): void
    {
        $scopeKey = $branchId ?? self::PROVIDER_WIDE;
        $now = now();

        $existing = DB::table('provider_role_assignments')
            ->where('provider_id', $providerId)
            ->where('membership_id', $membershipId)
            ->where('role', $role)
            ->where('branch_scope_key', $scopeKey)
            ->value('id');

        if ($existing !== null) {
            DB::table('provider_role_assignments')
                ->where('provider_id', $providerId)
                ->where('id', $existing)
                ->update([
                    'status' => 'active',
                    'starts_at' => $now,
                    'ends_at' => null,
                    'revoked_at' => null,
                    'granted_by_user_id' => $actorId,
                    'updated_at' => $now,
                ]);

            return;
        }

        app(AccessCache::class)->flush();

        DB::table('provider_role_assignments')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $providerId,
            'membership_id' => $membershipId,
            'role' => $role,
            'branch_id' => $branchId,
            'status' => 'active',
            'starts_at' => $now,
            'granted_by_user_id' => $actorId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        // A supervisor runs the centre, so the centre's work is theirs. The role alone is
        // not a grant: the booking route asks for `booking` directly, and a supervisor made
        // without these rows was refused every one of them - including at his own desk.
        // Provider-wide and only on this provider, so it cannot reach another centre.
        if ($role === 'provider_supervisor') {
            $this->grantCapabilities($providerId, $membershipId, self::SUPERVISOR_CAPABILITIES, null, $actorId);
        }
    }

    /**
     * @param  array<int, string>  $capabilities
     */
    private function grantCapabilities(string $providerId, string $membershipId, array $capabilities, ?string $branchId, string $actorId, string $source = 'role_default'): void
    {
        foreach ($capabilities as $capability) {
            $scopeKey = $branchId ?? self::PROVIDER_WIDE;
            $now = now();

            $existing = DB::table('provider_capability_assignments')
                ->where('provider_id', $providerId)
                ->where('membership_id', $membershipId)
                ->where('capability', $capability)
                ->where('branch_scope_key', $scopeKey)
                ->value('id');

            if ($existing !== null) {
                DB::table('provider_capability_assignments')
                    ->where('provider_id', $providerId)
                    ->where('id', $existing)
                    ->update([
                        'status' => 'active',
                        'source' => $source,
                        'starts_at' => $now,
                        'ends_at' => null,
                        'revoked_at' => null,
                        'granted_by_user_id' => $actorId,
                        'updated_at' => $now,
                    ]);

                continue;
            }

            app(AccessCache::class)->flush();

            DB::table('provider_capability_assignments')->insert([
                'id' => (string) Str::uuid(),
                'provider_id' => $providerId,
                'membership_id' => $membershipId,
                'capability' => $capability,
                'source' => $source,
                'branch_id' => $branchId,
                'status' => 'active',
                'starts_at' => $now,
                'granted_by_user_id' => $actorId,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    /**
     * @param  array<int, string>  $membershipIds
     * @return array<string, array<int, string>>
     */
    /**
     * The branches a member's active grants name. Empty for a provider-wide member:
     * a grant with no branch is the whole centre by definition.
     *
     * @param  array<int, string>  $membershipIds
     * @return array<string, array<int, string>>
     */
    private function branchScopes(string $providerId, array $membershipIds): array
    {
        $rows = DB::table('provider_role_assignments')
            ->where('provider_id', $providerId)
            ->whereIn('membership_id', $membershipIds)
            ->where('status', 'active')
            ->whereNull('revoked_at')
            ->whereNotNull('branch_id')
            ->get(['membership_id', 'branch_id']);

        $grouped = [];

        foreach ($rows as $row) {
            /** @var array<string, mixed> $grant */
            $grant = (array) $row;
            $grouped[(string) $grant['membership_id']][] = (string) $grant['branch_id'];
        }

        return array_map(static fn (array $list): array => array_values(array_unique($list)), $grouped);
    }

    /**
     * Where a member works. The grants a member already holds are re-written at the
     * branches they are given: the roles and the capabilities stay exactly as they
     * were, and only their reach changes. A branch the member no longer holds is
     * revoked, which is what closes the desk there - the booking, the check-in and the
     * money all ask the branch the work lives in.
     *
     * An empty list is the whole centre: the grant rows then name no branch, which is
     * what a hire wrote before this screen existed.
     *
     * @param  array<int, string>  $branchIds
     * @return array<string, mixed>
     */
    public function setBranches(string $providerId, string $membershipId, string $actorId, array $branchIds): array
    {
        // Where a member works is the centre's arrangement, not one branch's: moving
        // somebody in or out of a branch is the manager's decision.
        if ($this->staffBranchScope($providerId, $actorId) !== null) {
            throw new StaffRefused('branch_scope_forbidden', 403, 'نقل الأعضاء بين الفروع ليس من صلاحيات مدير الفرع.');
        }

        $wanted = [];

        foreach (array_values(array_unique($branchIds)) as $branchId) {
            $resolved = $this->resolveBranch($providerId, $branchId);

            if ($resolved !== null) {
                $wanted[] = $resolved;
            }
        }

        $scopeKeys = $wanted === [] ? [self::PROVIDER_WIDE] : $wanted;

        DB::transaction(function () use ($providerId, $membershipId, $actorId, $scopeKeys): void {
            $this->lockedMembership($providerId, $membershipId);

            $now = now();

            /** @var array<int, array{table: string, column: string}> $kinds */
            $kinds = [
                ['table' => 'provider_role_assignments', 'column' => 'role'],
                ['table' => 'provider_capability_assignments', 'column' => 'capability'],
            ];

            foreach ($kinds as $kind) {
                // Only a capability row carries the source it was granted from; a role
                // row has no such column, so the select names what the table has.
                $columns = ['id', $kind['column'], 'branch_id', 'branch_scope_key'];

                if ($kind['table'] === 'provider_capability_assignments') {
                    $columns[] = 'source';
                }

                $rows = DB::table($kind['table'])
                    ->where('provider_id', $providerId)
                    ->where('membership_id', $membershipId)
                    ->where('status', 'active')
                    ->whereNull('revoked_at')
                    ->get($columns);

                // The reach the member holds today, kept per grant: a role or a
                // capability is re-written at the new branches with its own source, so a
                // hand-written grant stays hand-written.
                $held = [];

                foreach ($rows as $row) {
                    /** @var array<string, mixed> $grant */
                    $grant = (array) $row;
                    $held[(string) $grant[$kind['column']]] ??= [
                        'source' => isset($grant['source']) ? (string) $grant['source'] : null,
                        'scope' => $grant['branch_id'] === null ? self::PROVIDER_WIDE : (string) $grant['branch_id'],
                    ];
                }

                foreach ($rows as $row) {
                    /** @var array<string, mixed> $grant */
                    $grant = (array) $row;
                    $scope = $grant['branch_id'] === null ? self::PROVIDER_WIDE : (string) $grant['branch_id'];

                    if (in_array($scope, $scopeKeys, true)) {
                        continue;
                    }

                    DB::table($kind['table'])
                        ->where('provider_id', $providerId)
                        ->where('id', (string) $grant['id'])
                        ->update([
                            'status' => 'revoked',
                            'revoked_at' => $now,
                            'updated_at' => $now,
                        ]);
                }

                foreach ($held as $value => $meta) {
                    foreach ($scopeKeys as $scopeKey) {
                        $branchId = $scopeKey === self::PROVIDER_WIDE ? null : $scopeKey;

                        // The scope key is unique whatever a row's status, so a grant this
                        // member held here before is brought back rather than inserted
                        // beside itself: revoking then inserting collided on the unique
                        // index and answered 500 to the manager saving the branches.
                        $existingRow = DB::table($kind['table'])
                            ->where('provider_id', $providerId)
                            ->where('membership_id', $membershipId)
                            ->where($kind['column'], $value)
                            ->where('branch_scope_key', $scopeKey)
                            ->first(['id', 'status', 'revoked_at']);

                        if ($existingRow !== null) {
                            /** @var array<string, mixed> $heldRow */
                            $heldRow = (array) $existingRow;

                            if ((string) ($heldRow['status'] ?? '') !== 'active' || $heldRow['revoked_at'] !== null) {
                                DB::table($kind['table'])
                                    ->where('provider_id', $providerId)
                                    ->where('id', (string) $heldRow['id'])
                                    ->update([
                                        'status' => 'active',
                                        'revoked_at' => null,
                                        'branch_id' => $branchId,
                                        'starts_at' => $now,
                                        'ends_at' => null,
                                        'granted_by_user_id' => $actorId,
                                        'updated_at' => $now,
                                    ]);
                            }

                            continue;
                        }

                        $insert = [
                            'id' => (string) Str::uuid(),
                            'provider_id' => $providerId,
                            'membership_id' => $membershipId,
                            $kind['column'] => $value,
                            'branch_id' => $branchId,
                            'status' => 'active',
                            'starts_at' => $now,
                            'granted_by_user_id' => $actorId,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ];

                        if ($meta['source'] !== null) {
                            $insert['source'] = $meta['source'];
                        }

                        DB::table($kind['table'])->insert($insert);
                    }
                }
            }

        });

        app(AccessCache::class)->flush();

        return $this->member($providerId, $membershipId);
    }

    /**
     * @param  array<int, string>  $membershipIds
     * @return array<string, array<int, string>>
     */
    private function activeGrants(string $providerId, string $table, string $column, array $membershipIds): array
    {
        $now = now();

        $rows = DB::table($table)
            ->where('provider_id', $providerId)
            ->whereIn('membership_id', $membershipIds)
            ->where('status', 'active')
            ->whereNull('revoked_at')
            ->where(function (Builder $query) use ($now): void {
                $query->whereNull('starts_at')->orWhere('starts_at', '<=', $now);
            })
            ->where(function (Builder $query) use ($now): void {
                $query->whereNull('ends_at')->orWhere('ends_at', '>', $now);
            })
            ->get(['membership_id', $column]);

        $grouped = [];

        foreach ($rows as $row) {
            /** @var array<string, mixed> $grant */
            $grant = (array) $row;
            $grouped[(string) $grant['membership_id']][] = (string) $grant[$column];
        }

        return $grouped;
    }
}
