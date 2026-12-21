<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Authorization\ProviderAccess;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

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
    public function index(Request $request, string $provider): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $search = $request->query('q');
        $perPage = min(100, max(1, (int) $request->query('per_page', '25')));
        $branch = $request->query('branch_id');

        $access = new ProviderAccess((string) $user->id);
        $providerWide = $access->hasRole($provider, 'provider_supervisor')
            || $access->hasCapability($provider, 'operations');

        if (! $providerWide && (! is_string($branch) || $branch === '')) {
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
            'phone' => ['required', 'string', 'max:20'],
            'confirmed' => ['accepted'],
        ]);

        $phone = trim((string) $data['phone']);

        $existing = DB::table('patients')->where('phone', $phone)->whereNull('user_id')->first();

        if ($existing === null) {
            return response()->json(['reason' => 'patient_not_found'], 404);
        }

        /** @var array<string, mixed> $row */
        $row = (array) $existing;
        $patientId = (string) $row['id'];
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
            $existing = DB::table('patients')->where('phone', $phone)->whereNull('user_id')->first();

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
