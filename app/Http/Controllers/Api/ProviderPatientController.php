<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Authorization\ClinicalAccess;
use App\Authorization\ProviderAccess;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\PatientPhoto;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * The provider's own patients, searchable by name or phone.
 *
 * A patient belongs to a provider only through an appointment they hold with it, so the
 * list is derived from the provider's own appointments and never from the whole patients
 * table. Nothing clinical is returned: the name, the contact the front desk needs, and
 * how many visits link them to this provider.
 *
 * The branch rule is the appointment list's rule, because the list is the same rows: a
 * member whose grant covers one branch reads that branch, and naming no branch is not a
 * request for all of them.
 */
final class ProviderPatientController extends Controller
{
    /** How long a preview's token is good for, in minutes. */
    private const LINK_TOKEN_MINUTES = 10;

    public function index(Request $request, string $provider): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $search = $request->query('q');
        $perPage = min(100, max(1, (int) $request->query('per_page', '25')));
        $branch = $request->query('branch_id');

        $branchId = is_string($branch) && Str::isUuid($branch) ? $branch : null;

        $access = new ProviderAccess((string) $user->id);
        $post = $this->post($provider, (string) $user->id);

        // Who reaches patients, and how. The manager, the call centre and a doctor read
        // the directory; the accountant reads none of it. The desk gets neither the list
        // nor a name search - only the number it was given, which is what it needs to find
        // the person on the line and to add them when nobody here has seen them yet. A
        // refusal says which refusal it is, because an empty page cannot be told from
        // "there are none", and that is what made a screen lie.
        $phoneOnly = $post === 'reception' ? $this->phoneQuery($search) : null;

        if ($post === 'reception' && $phoneOnly === null) {
            return response()->json(['reason' => 'phone_lookup_required'], 403);
        }

        if ($post !== 'reception' && ! $this->readsTheDirectory($access, $provider, $post)) {
            return response()->json(['reason' => 'patient_directory_forbidden'], 403);
        }

        // The payload carries the branch, so the question is about that branch: a
        // provider-wide member may ask for any of them, and a branch-scoped one only for
        // the branch the grant names. Naming no branch stays the provider-wide read.
        // A member whose grants are held provider-wide names no branch, because there is
        // none to name: the memberships answer says provider_wide for them.
        $providerWide = $access->hasRole($provider, 'provider_supervisor')
            || $post === 'doctor'
            || $access->hasCapability($provider, 'operations')
            || $access->hasCapability($provider, 'booking')
            || $access->isProviderWide($provider);

        if (! $providerWide) {
            if ($branchId === null) {
                return response()->json(['reason' => 'branch_scope_required'], 403);
            }

            if (! $access->mayActOnBranch($provider, 'operations', $branchId)
                && ! $access->mayActOnBranch($provider, 'booking', $branchId)) {
                return response()->json(['reason' => 'branch_scope_forbidden'], 403);
            }
        }

        // Who is this centre's patient. A visit is one way in and a link is the other: a
        // person who registered here, or whom the desk entered, is this centre's from the
        // link alone, and a directory built only from visits could not see them at all.
        //
        // A link is not a visit, so it is not everybody's row. A registered account with
        // no visit belongs to the people who work the customers list - the manager and the
        // call centre - and not to the desk, whose reach is one number at a time.
        $manager = $post === 'supervisor'
            || $post === 'call_center'
            || $access->hasRole($provider, 'provider_supervisor');

        $related = $manager
            ? DB::table('appointments')
                ->where('provider_id', $provider)
                ->select('patient_id')
                ->distinct()
                ->union(DB::table('provider_patient_links')
                    ->where('provider_id', $provider)
                    ->select('patient_id')
                    ->distinct())
            : DB::table('appointments')
                ->where('provider_id', $provider)
                ->when($branchId !== null, static fn (Builder $query): Builder => $query->where('branch_id', $branchId))
                ->select('patient_id')
                ->distinct();

        $onlyNoVisits = $request->query('visits') === 'none';
        $recentFirst = $request->query('sort') === 'recent';

        $page = DB::query()
            ->fromSub($related, 'rel')
            ->join('patients as pt', 'pt.id', '=', 'rel.patient_id')
            ->leftJoin('users as pu', 'pu.id', '=', 'pt.user_id')
            // The visits inside the branch being asked about, which is the count the
            // screen has always shown.
            ->leftJoin('appointments as a', function ($join) use ($provider, $branchId): void {
                $join->on('a.patient_id', '=', 'pt.id')->where('a.provider_id', '=', $provider);

                if ($branchId !== null) {
                    $join->where('a.branch_id', '=', $branchId);
                }
            })
            // Every visit this centre holds, whatever the branch: a patient seen at
            // another branch has been seen, and the mark that says otherwise would be a
            // false statement about a person on a screen the desk reads out loud. With no
            // branch named the two sets are the same rows, and the join is not made twice.
            ->when($branchId !== null, function (Builder $query) use ($provider): void {
                $query->leftJoin('appointments as all_a', function ($join) use ($provider): void {
                    $join->on('all_a.patient_id', '=', 'pt.id')->where('all_a.provider_id', '=', $provider);
                });
            })
            ->when($phoneOnly !== null, function (Builder $query) use ($phoneOnly): void {
                $query->where(function (Builder $inner) use ($phoneOnly): void {
                    $inner->where('pt.phone', 'like', '%'.$phoneOnly.'%')
                        ->orWhere('pu.phone', 'like', '%'.$phoneOnly.'%');
                });
            })
            ->when($phoneOnly === null && is_string($search) && trim($search) !== '', function (Builder $query) use ($search): void {
                $term = '%'.addcslashes(trim($search), '\\%_').'%';
                // A number typed into the directory's one box is read as a number, the
                // same way the desk's own lookup reads it: `01156198004` and
                // `٠١١٥٦١٩٨٠٠٤` both have to find `+201156198004`.
                $digits = self::numberDigits(trim($search));
                $numeric = $digits !== null && strlen($digits) >= 8 ? '%'.$digits.'%' : null;

                $query->where(function (Builder $inner) use ($term, $numeric): void {
                    $inner->where('pt.display_name', 'like', $term)
                        ->orWhere('pt.phone', 'like', $numeric ?? $term)
                        ->orWhere('pu.phone', 'like', $numeric ?? $term);
                });
            })
            ->groupBy('pt.id', 'pt.display_name', 'pt.phone', 'pu.phone')
            ->when($onlyNoVisits, static fn (Builder $query): Builder => $query->havingRaw($branchId === null ? 'COUNT(a.id) = 0' : 'COUNT(all_a.id) = 0'))
            ->when($recentFirst, static fn (Builder $query): Builder => $query->orderByDesc('last_visit_at'))
            ->when(! $recentFirst, static fn (Builder $query): Builder => $query->orderBy('pt.display_name'))
            ->select([
                'pt.id',
                'pt.display_name',
                DB::raw('COALESCE(pt.phone, pu.phone) as phone'),
                DB::raw('COUNT(DISTINCT a.id) as appointment_count'),
                DB::raw(($branchId === null ? 'COUNT(DISTINCT a.id)' : 'COUNT(DISTINCT all_a.id)').' as visit_total'),
                DB::raw(($branchId === null ? 'MAX(a.starts_at)' : 'MAX(all_a.starts_at)').' as last_visit_at'),
            ])
            ->paginate($perPage);

        $patients = $page->items();

        // The faces for the page, in one query: the directory draws a row per patient,
        // and a lookup per row is a statement per patient on a screen the desk keeps open.
        $photoUrls = PatientPhoto::urlsFor(array_map(
            static fn (object $row): string => (string) $row->id,
            $patients,
        ));

        $data = array_map(static fn (object $row): array => [
            'patient_id' => (string) $row->id,
            'display_name' => (string) $row->display_name,
            'phone' => $row->phone === null ? null : (string) $row->phone,
            'appointment_count' => (int) $row->appointment_count,
            // Registered here and never seen: the mark the manager's list draws, and the
            // reason this row is on the list at all.
            'registered_no_visit' => (int) $row->visit_total === 0,
            'last_visit_at' => $row->last_visit_at === null ? null : (string) $row->last_visit_at,
            // Drawn now, from the row that holds the bytes: the console puts it
            // straight into an image, and a link minted at upload time died
            // minutes later. The links were read for the page in one query.
            'photo_url' => $photoUrls[(string) $row->id] ?? null,
        ], $patients);

        // The desk's reach is one number. When the number belongs to somebody who
        // registered here and has not been seen, "no such patient" would be a lie the
        // person on the line has to argue with: the row is answered as a name with the
        // mark on it and no id, so it says the account exists and nothing more. The list
        // itself never carries these rows for a member who is not the manager.
        if ($phoneOnly !== null && ! $manager) {
            $stubs = DB::table('provider_patient_links as l')
                ->join('patients as pt', 'pt.id', '=', 'l.patient_id')
                ->leftJoin('users as pu', 'pu.id', '=', 'pt.user_id')
                ->where('l.provider_id', $provider)
                ->where(function (Builder $inner) use ($phoneOnly): void {
                    $inner->where('pt.phone', 'like', '%'.$phoneOnly.'%')
                        ->orWhere('pu.phone', 'like', '%'.$phoneOnly.'%');
                })
                ->whereNotExists(static function (Builder $inner) use ($provider): void {
                    $inner->select(DB::raw('1'))
                        ->from('appointments as seen')
                        ->whereColumn('seen.patient_id', 'pt.id')
                        ->where('seen.provider_id', $provider);
                })
                ->limit(20)
                ->get(['pt.display_name', DB::raw('COALESCE(pt.phone, pu.phone) as phone')]);

            foreach ($stubs as $stub) {
                $data[] = [
                    'patient_id' => null,
                    'display_name' => (string) $stub->display_name,
                    'phone' => $stub->phone === null ? null : (string) $stub->phone,
                    'appointment_count' => 0,
                    'registered_no_visit' => true,
                    'last_visit_at' => null,
                    'photo_url' => null,
                ];
            }
        }

        return response()->json([
            'data' => $data,
            'meta' => [
                'total' => $page->total(),
                'per_page' => $page->perPage(),
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
            ],
        ]);
    }

    /**
     * One patient of this centre: who they are, what they have had here, and what is
     * next.
     *
     * The answer is operational: a name, a number and the visits the centre already
     * holds. Clinical content is not here - the medical file is its own route with its
     * own rule - and the only hint about it is whether this caller may open it.
     */
    public function show(Request $request, string $provider, string $patient): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $access = new ProviderAccess((string) $user->id);
        $branch = $request->query('branch_id');
        $supervisor = $access->hasRole($provider, 'provider_supervisor');
        $clinical = $access->hasCapability($provider, 'clinical');

        abort_unless(
            $supervisor
            || $clinical
            || $access->hasCapability($provider, 'operations')
            || $access->hasCapability($provider, 'booking'),
            403,
            'patient_read_forbidden',
        );

        // A grant that names one branch reads one branch: naming another branch is
        // refused rather than answered with rows the member cannot work.
        if (is_string($branch) && Str::isUuid($branch)) {
            abort_unless(
                $supervisor
                || $clinical
                || $access->hasCapability($provider, 'operations', $branch)
                || $access->hasCapability($provider, 'booking', $branch),
                403,
                'branch_scope_forbidden',
            );
        }

        // The patient belongs to this centre through a visit or an explicit link. A visit
        // is everybody's who may read the file; a link alone belongs to the manager and the
        // call centre, who work the customers list, and not to the desk.
        $seenHere = DB::table('appointments')
            ->where('provider_id', $provider)
            ->where('patient_id', $patient)
            ->exists();

        $linkedHere = DB::table('provider_patient_links')
            ->where('provider_id', $provider)
            ->where('patient_id', $patient)
            ->exists();

        $post = $this->post($provider, (string) $user->id);
        $manager = $supervisor || $post === 'supervisor' || $post === 'call_center';

        $related = $seenHere || ($manager && $linkedHere);

        if (! $related) {
            // A patient of another centre is not found, not forbidden: this answer must
            // not confirm that an id belongs to a person the caller may not see.
            return response()->json(['reason' => 'patient_not_found'], 404);
        }

        $row = DB::table('patients as pt')
            ->leftJoin('users as pu', 'pu.id', '=', 'pt.user_id')
            ->where('pt.id', $patient)
            ->first([
                'pt.id',
                'pt.display_name',
                'pt.date_of_birth',
                'pt.created_at',
                DB::raw('COALESCE(pt.phone, pu.phone) as phone'),
            ]);

        if ($row === null) {
            return response()->json(['reason' => 'patient_not_found'], 404);
        }

        /** @var array<string, mixed> $identity */
        $identity = (array) $row;

        $visits = DB::table('appointments as a')
            ->leftJoin('doctor_profiles as dp', 'dp.id', '=', 'a.doctor_profile_id')
            ->leftJoin('users as du', 'du.id', '=', 'dp.user_id')
            ->leftJoin('doctor_service_branches as o', 'o.id', '=', 'a.offering_id')
            ->leftJoin('provider_services as s', 's.id', '=', 'o.provider_service_id')
            ->leftJoin('branches as b', 'b.id', '=', 'a.branch_id')
            ->where('a.provider_id', $provider)
            ->where('a.patient_id', $patient)
            ->orderByDesc('a.starts_at')
            ->limit(50)
            ->get([
                'a.id',
                'a.starts_at',
                'a.status',
                // The call centre's axis travels with the visit: without it the file drew
                // a booked visit as «مؤكد», because a status of confirmed was all it had
                // to go on and the call had not been made yet.
                'a.confirmation_state',
                'a.booking_reference',
                'du.name as doctor_name',
                's.name_ar as service_name_ar',
                // What the visit is: an ordinary visit, or the follow-up a doctor asked for.
                'a.kind',
                's.name_en as service_name_en',
                'b.name as branch_name',
                'b.timezone as branch_timezone',
            ]);

        // The soonest visit still to come, not the furthest. The list is newest first, so
        // the nearest one is the last match rather than the first: a patient booked again
        // next week and again in March was shown March on the tile that says "the next
        // visit", and the desk rang about the wrong day.
        $upcoming = $visits
            ->filter(static fn (object $visit): bool => in_array((string) $visit->status, ['confirmed', 'checked_in', 'in_progress', 'pending_approval', 'awaiting_payment'], true)
                && strtotime((string) $visit->starts_at) >= now()->getTimestamp())
            ->sortBy(static fn (object $visit): int => (int) strtotime((string) $visit->starts_at))
            ->first();

        $medicalFileAllowed = false;

        try {
            $medicalFileAllowed = app(ClinicalAccess::class)
                ->mayReadPatientFile($provider, $patient, (string) $user->id);
        } catch (Throwable) {
            // A refused read is a false hint, never an error on an operational screen.
            $medicalFileAllowed = false;
        }

        return response()->json([
            'patient' => [
                'id' => (string) $identity['id'],
                'name' => (string) $identity['display_name'],
                'phone' => $identity['phone'] === null ? null : (string) $identity['phone'],
                'date_of_birth' => $identity['date_of_birth'] === null ? null : (string) $identity['date_of_birth'],
                'since' => $identity['created_at'] === null ? null : (string) $identity['created_at'],
                // The face the branch sees on this record. Absolute, so the console
                // puts it straight into an image without prefixing anything.
                'photo_url' => PatientPhoto::urlFor((string) $identity['id']),
            ],
            'stats' => [
                'visits' => $visits->count(),
                'completed' => $visits->filter(static fn (object $visit): bool => (string) $visit->status === 'completed')->count(),
                'no_shows' => $visits->filter(static fn (object $visit): bool => (string) $visit->status === 'no_show')->count(),
                'last_visit_at' => $visits->first() === null ? null : (string) $visits->first()->starts_at,
                'next_visit_at' => $upcoming === null ? null : (string) $upcoming->starts_at,
            ],
            'medical_file_allowed' => $medicalFileAllowed,
            'visits' => $visits->map(static fn (object $visit): array => [
                'id' => (string) $visit->id,
                'starts_at' => (string) $visit->starts_at,
                'status' => (string) $visit->status,
                'confirmation_state' => $visit->confirmation_state === null ? null : (string) $visit->confirmation_state,
                'booking_reference' => $visit->booking_reference === null ? null : (string) $visit->booking_reference,
                'doctor_name' => $visit->doctor_name,
                'service_name' => $visit->service_name_ar ?? $visit->service_name_en,
                'kind' => (string) ($visit->kind ?? 'visit'),
                'branch_name' => $visit->branch_name,
                'branch_timezone' => $visit->branch_timezone,
            ])->values()->all(),
        ]);
    }

    /**
     * The desk says it verified the person behind a number this clinic has never seen.
     *
     * The phone is the only thing the client sends back: the patient's identity is
     * resolved here, and the answer is the first time this clinic learns the name. The
     * link is written with who made it and when, so the relationship is a decision on the
     * record rather than an inference from a phone number.
     */
    public function preview(Request $request, string $provider): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $access = new ProviderAccess((string) $user->id);
        abort_unless(
            $access->hasRole($provider, 'provider_supervisor') || $access->hasCapability($provider, 'operations'),
            403,
            'operations_capability_required',
        );

        $data = $request->validate([
            'phone' => ['required', 'string', 'max:20'],
        ]);

        $phone = trim((string) $data['phone']);

        $existing = DB::table('patients')->where('phone', $phone)->first();

        if ($existing === null) {
            return response()->json(['reason' => 'patient_not_found'], 404);
        }

        /** @var array<string, mixed> $row */
        $row = (array) $existing;
        $patientId = (string) $row['id'];

        $linked = DB::table('provider_patient_links')
            ->where('provider_id', $provider)
            ->where('patient_id', $patientId)
            ->exists();

        // A name is shown once, to a person who then says yes. Reading it and making the
        // link are two requests, and the second one carries a token this server issued
        // for this patient, this clinic and this actor, with a short life: a phone number
        // typed into a preview is not a decision, and a `confirmed: true` the client types
        // for itself is not one either. The patient's id is not in the answer; the token
        // is the only handle the confirm accepts.
        $token = Crypt::encryptString(json_encode([
            'patient_id' => $patientId,
            'provider_id' => $provider,
            'actor_id' => (string) $user->id,
            'expires_at' => now()->addMinutes(self::LINK_TOKEN_MINUTES)->getTimestamp(),
        ], JSON_THROW_ON_ERROR));

        return response()->json([
            'patient' => [
                'display_name' => (string) $row['display_name'],
                'phone' => $row['phone'] === null ? null : (string) $row['phone'],
                'photo_url' => PatientPhoto::urlFor((string) $row['id']),
            ],
            'linked' => $linked,
            'token' => $token,
            'expires_in' => self::LINK_TOKEN_MINUTES * 60,
        ]);
    }

    /**
     * The explicit link, written only for a preview this server issued.
     *
     * The link is written with who made it and when, so the relationship is a decision on
     * the record rather than an inference from a phone number.
     */
    public function link(Request $request, string $provider): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $access = new ProviderAccess((string) $user->id);
        abort_unless(
            $access->hasRole($provider, 'provider_supervisor') || $access->hasCapability($provider, 'operations'),
            403,
            'operations_capability_required',
        );

        $data = $request->validate([
            'token' => ['required', 'string', 'max:4096'],
        ]);

        $payload = $this->readLinkToken((string) $data['token'], $provider, (string) $user->id);

        if ($payload === null) {
            return response()->json(['reason' => 'link_token_invalid'], 422);
        }

        $patientId = (string) $payload['patient_id'];

        $existing = DB::table('patients')->where('id', $patientId)->first();

        if ($existing === null) {
            return response()->json(['reason' => 'patient_not_found'], 404);
        }

        /** @var array<string, mixed> $row */
        $row = (array) $existing;
        $now = now();

        $linked = DB::table('provider_patient_links')
            ->where('provider_id', $provider)
            ->where('patient_id', $patientId)
            ->exists();

        if (! $linked) {
            DB::table('provider_patient_links')->insert([
                'id' => (string) Str::uuid(),
                'provider_id' => $provider,
                'patient_id' => $patientId,
                'linked_by' => (string) $user->id,
                'reason' => 'desk_identity_check',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        return response()->json([
            'patient' => [
                'id' => $patientId,
                'display_name' => (string) $row['display_name'],
                'phone' => $row['phone'] === null ? null : (string) $row['phone'],
                'photo_url' => PatientPhoto::urlFor($patientId),
            ],
            'existing' => true,
            'linked' => true,
        ]);
    }

    /**
     * The payload a token carries, or null when it is not one this server issued for this
     * clinic, this actor, and this moment.
     *
     * @return array{patient_id: string, provider_id: string, actor_id: string, expires_at: int}|null
     */
    private function readLinkToken(string $token, string $provider, string $actorId): ?array
    {
        try {
            $decoded = json_decode(Crypt::decryptString($token), true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            return null;
        }

        if (! is_array($decoded)) {
            return null;
        }

        /** @var array<string, mixed> $payload */
        $payload = $decoded;

        if (($payload['provider_id'] ?? null) !== $provider
            || ($payload['actor_id'] ?? null) !== $actorId
            || (int) ($payload['expires_at'] ?? 0) < now()->getTimestamp()
            || ! is_string($payload['patient_id'] ?? null)) {
            return null;
        }

        return [
            'patient_id' => (string) $payload['patient_id'],
            'provider_id' => (string) $payload['provider_id'],
            'actor_id' => (string) $payload['actor_id'],
            'expires_at' => (int) $payload['expires_at'],
        ];
    }

    /**
     * A patient record the front desk creates for a walk-in.
     *
     * Additive to the booking path and separate from the patient's own signup: this row
     * carries no login (user_id stays null), and the staff member who created it is the
     * actor. A phone the centre already knows is not duplicated; the existing record is
     * returned instead, so the desk books the visit against one patient, not two.
     */
    public function store(Request $request, string $provider): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $access = new ProviderAccess((string) $user->id);
        // Adding a person is the booking posts' work: the desk registers a walk-in, and
        // the phone line registers the person it is booking while they are still on the
        // line. The call centre holds `booking` and not `operations`, so a check on
        // operations alone refused the one action the phone line cannot work without.
        abort_unless(
            $access->hasRole($provider, 'provider_supervisor')
            || $access->hasCapability($provider, 'operations')
            || $access->hasCapability($provider, 'booking'),
            403,
            'operations_capability_required',
        );

        $data = $request->validate([
            'display_name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:20'],
            'date_of_birth' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'email' => ['nullable', 'email', 'max:254'],
        ]);

        $phone = isset($data['phone']) ? trim((string) $data['phone']) : '';

        // Two presses of the same button must make one patient, not two. The lookup and
        // the insert are one transaction, and the lookup takes the lock the phone's index
        // gives it: a second request waits there, and when it goes ahead it reads the row
        // the first one wrote. Without the lock both read "no such number" and both insert,
        // and patients.phone is an index rather than a unique key, so the schema would let
        // them - a duplicate patient is the kind of mess a clinic never cleans up.
        return DB::transaction(function () use ($provider, $data, $phone, $user): JsonResponse {
            if ($phone !== '') {
                // Any row with this number, whether or not it carries a login: a person who
                // registered from the app has a user_id, and looking only at rows without one
                // missed them and made a second patient row with the same phone - a visit
                // booked onto a record their own account never sees. A row with a login that
                // this clinic does not already hold a visit for is not the desk's to create:
                // the person is verified and the record linked, on purpose.
                $existing = DB::table('patients')->where('phone', $phone)->lockForUpdate()->first();

                if ($existing !== null) {
                    /** @var array<string, mixed> $row */
                    $row = (array) $existing;
                    $patientId = (string) $row['id'];

                    // A phone number is not proof of a relationship with this clinic. Only a
                    // patient who already has a visit here is answered with; anybody else is
                    // answered as not found, so a walk-in search cannot read another clinic's
                    // patient by guessing a number.
                    $related = DB::table('appointments')
                        ->where('provider_id', $provider)
                        ->where('patient_id', $patientId)
                        ->exists()
                        || DB::table('provider_patient_links')
                            ->where('provider_id', $provider)
                            ->where('patient_id', $patientId)
                            ->exists();

                    if (! $related) {
                        // The number is known to the platform but not to this clinic. Nothing
                        // about that patient is said here: the desk is asked to verify the
                        // person and to link the record on purpose.
                        return response()->json(['requires_link' => true]);
                    }

                    return response()->json([
                        'patient' => [
                            'id' => $patientId,
                            'display_name' => (string) $row['display_name'],
                            'phone' => $row['phone'] === null ? null : (string) $row['phone'],
                        ],
                        'existing' => true,
                    ]);
                }
            }

            $id = (string) Str::uuid();
            $now = now();

            DB::table('patients')->insert([
                'id' => $id,
                'user_id' => null,
                'display_name' => (string) $data['display_name'],
                'date_of_birth' => $data['date_of_birth'] ?? null,
                'phone' => $phone === '' ? null : $phone,
                'email' => $data['email'] ?? null,
                'locale' => 'ar',
                'status' => 'active',
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            // The desk that registered the walk-in knows them. The link is what the
            // clinic's own patient list reads, and without it the record the desk had just
            // made was invisible to the desk, and a second press was answered with "verify
            // this person" about somebody this clinic had entered itself.
            DB::table('provider_patient_links')->insert([
                'id' => (string) Str::uuid(),
                'provider_id' => $provider,
                'patient_id' => $id,
                'linked_by' => (string) $user->id,
                'reason' => 'desk_registered',
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            return response()->json([
                'patient' => [
                    'id' => $id,
                    'display_name' => (string) $data['display_name'],
                    'phone' => $phone === '' ? null : $phone,
                ],
                'existing' => false,
            ], 201);
        });
    }

    /**
     * Whether this member reads the centre's patient directory at all.
     *
     * The manager, the call centre and a doctor do; the desk and the accountant do not.
     * A member with no post recorded - an account older than the post, or a fixture -
     * is judged by the grants the directory has always accepted.
     */
    private function readsTheDirectory(ProviderAccess $access, string $provider, ?string $post): bool
    {
        return match ($post) {
            'supervisor', 'call_center', 'doctor' => true,
            'reception', 'accountant' => false,
            default => $access->hasRole($provider, 'provider_supervisor')
                || $access->hasCapabilityOnAnyBranch($provider, 'operations')
                || $access->hasCapabilityOnAnyBranch($provider, 'booking'),
        };
    }

    /** The post this member holds at the centre, when it has one. */
    private function post(string $provider, string $userId): ?string
    {
        $post = DB::table('provider_memberships')
            ->where('provider_id', $provider)
            ->where('user_id', $userId)
            ->where('status', 'active')
            ->value('post');

        return is_string($post) && $post !== '' ? $post : null;
    }

    /**
     * The number the desk typed, when what it typed is a number.
     *
     * A number is the desk's whole reach into patients: the digits the person on the line
     * gave them, not a word that could be walked page by page like a directory. A name, or
     * a fragment too short to be a whole number, is not a lookup - it is a list request.
     */
    private function phoneQuery(mixed $search): ?string
    {
        if (! is_string($search)) {
            return null;
        }

        $typed = trim($search);

        if ($typed === '' || preg_match('/\p{L}/u', $typed) === 1) {
            return null;
        }

        $digits = self::numberDigits($typed);

        if ($digits === null || strlen($digits) < 8) {
            return null;
        }

        return $digits;
    }

    /**
     * The number a person typed, as the digits the centre stores.
     *
     * The centre stores E.164 (`+201156198004`); the desk reads out what the patient
     * says (`01156198004`), and a phone keyboard set to Arabic answers `٠١١٥٦١٩٨٠٠٤`.
     * They are the same line written three ways, so all three are read the same way: the
     * country code and the trunk zero are how it is written, not part of the number. The
     * stored number holds these digits, which is what makes the search match it.
     */
    private static function numberDigits(string $typed): ?string
    {
        // Arabic-Indic and Persian digits, which `\d` does not read as digits at all.
        $folded = strtr($typed, [
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
            '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
        ]);

        $digits = preg_replace('/\D+/', '', $folded);

        if (! is_string($digits) || $digits === '') {
            return null;
        }

        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        }

        if (str_starts_with($digits, '0')) {
            $digits = substr($digits, 1);
        } elseif (str_starts_with($digits, '20') && strlen($digits) > 10) {
            $digits = substr($digits, 2);
        }

        return $digits === '' ? null : $digits;
    }
}
