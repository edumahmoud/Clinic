<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Authorization\ProviderAccess;
use App\Http\Controllers\Controller;
use App\Models\User;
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

        $access = new ProviderAccess((string) $user->id);
        // The payload carries the branch, so the question is about that branch: a
        // provider-wide member may ask for any of them, and a branch-scoped one only for
        // the branch the grant names. Naming no branch stays the provider-wide read.
        if (is_string($branch) && $branch !== '') {
            if (! $access->mayActOnBranch($provider, 'operations', $branch)) {
                return response()->json(['reason' => 'branch_scope_forbidden'], 403);
            }
        } elseif (! $access->hasRole($provider, 'provider_supervisor')
            && ! $access->hasCapability($provider, 'operations')) {
            return response()->json(['reason' => 'branch_scope_required'], 403);
        }

        $page = DB::table('appointments as a')
            ->join('patients as pt', 'pt.id', '=', 'a.patient_id')
            ->leftJoin('users as pu', 'pu.id', '=', 'pt.user_id')
            ->where('a.provider_id', $provider)
            ->when(is_string($branch) && $branch !== '', static fn (Builder $query): Builder => $query->where('a.branch_id', $branch))
            ->when(is_string($search) && trim($search) !== '', function (Builder $query) use ($search): void {
                $term = '%'.addcslashes(trim($search), '\\%_').'%';
                $query->where(function (Builder $inner) use ($term): void {
                    $inner->where('pt.display_name', 'like', $term)
                        ->orWhere('pt.phone', 'like', $term)
                        ->orWhere('pu.phone', 'like', $term);
                });
            })
            ->groupBy('pt.id', 'pt.display_name', 'pt.phone', 'pu.phone')
            ->orderBy('pt.display_name')
            ->select([
                'pt.id',
                'pt.display_name',
                DB::raw('COALESCE(pt.phone, pu.phone) as phone'),
                DB::raw('COUNT(a.id) as appointment_count'),
            ])
            ->paginate($perPage);

        return response()->json([
            'data' => array_map(static fn (object $row): array => [
                'patient_id' => (string) $row->id,
                'display_name' => (string) $row->display_name,
                'phone' => $row->phone === null ? null : (string) $row->phone,
                'appointment_count' => (int) $row->appointment_count,
            ], $page->items()),
            'meta' => [
                'total' => $page->total(),
                'per_page' => $page->perPage(),
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
            ],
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
        abort_unless(
            $access->hasRole($provider, 'provider_supervisor') || $access->hasCapability($provider, 'operations'),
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

        if ($phone !== '') {
            // Any row with this number, whether or not it carries a login: a person who
            // registered from the app has a user_id, and looking only at rows without one
            // missed them and made a second patient row with the same phone - a visit
            // booked onto a record their own account never sees. A row with a login that
            // this clinic does not already hold a visit for is not the desk's to create:
            // the person is verified and the record linked, on purpose.
            $existing = DB::table('patients')->where('phone', $phone)->first();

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

        return response()->json([
            'patient' => [
                'id' => $id,
                'display_name' => (string) $data['display_name'],
                'phone' => $phone === '' ? null : $phone,
            ],
            'existing' => false,
        ], 201);
    }
}
