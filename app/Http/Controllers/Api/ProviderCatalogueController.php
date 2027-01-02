<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\RecordsAudit;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Scheduling\WeekOverlapException;
use App\Services\ProviderCatalogue;
use App\Support\BranchProfile;
use App\Support\DoctorPhoto;
use App\Support\SpecialtyPhoto;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * The clinic's own catalogue: branches, services, offerings, a doctor's weekly
 * schedule and the slots generated from it.
 *
 * Reaching these methods means the caller is an active member (`provider.access`)
 * and holds the `staff` capability or is the supervisor (`provider.staff`). The
 * rules below are per endpoint rather than in FormRequests, because each shape is
 * small and different.
 */
final class ProviderCatalogueController extends Controller
{
    use RecordsAudit;

    public function __construct(private readonly ProviderCatalogue $catalogue) {}

    public function storeBranch(Request $request, string $provider): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:40'],
            'name' => ['required', 'string', 'max:255'],
            'address_line' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:32'],
            'opening_hours' => ['nullable', 'array'],
            // A day is a string ("09:00-17:00", "closed"), an object with open, close
            // and an optional break, or the console's shape with its own list of
            // windows. All are accepted so a console that has not been updated yet
            // keeps working, and all are read by OpeningHours.
            'opening_hours.*' => ['nullable'],
            'hours' => ['nullable', 'array'],
            'hours.*' => ['nullable'],
            'city' => ['nullable', 'string', 'max:120'],
            'country_code' => ['nullable', 'string', 'size:2'],
            'timezone' => ['nullable', 'string', 'max:64'],
            'status' => ['nullable', 'in:active,suspended,closed'],
            // The branch the centre is known by. At most one, which the write enforces.
            'is_primary' => ['sometimes', 'boolean'],
            // The branch's pin on the map: both or neither, which the table's own
            // CHECK also enforces. The web console is the only place that sets it.
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
        ]);

        // `hours` is the console's name for the same column.
        if (! array_key_exists('opening_hours', $data) && array_key_exists('hours', $data)) {
            $data['opening_hours'] = $data['hours'];
        }

        return $this->attempt(function () use ($request, $provider, $data): JsonResponse {
            $branchId = $this->catalogue->createBranch($provider, $data);

            $this->audit($request, $provider, 'branch.created', 'branch', $branchId, [], $data);

            return response()->json(['branch_id' => $branchId], 201);
        });
    }

    public function updateBranch(Request $request, string $provider, string $branch): JsonResponse
    {
        $data = $request->validate([
            'code' => ['sometimes', 'string', 'max:40'],
            'name' => ['sometimes', 'string', 'max:255'],
            'address_line' => ['sometimes', 'nullable', 'string', 'max:255'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:32'],
            'opening_hours' => ['sometimes', 'nullable', 'array'],
            'opening_hours.*' => ['sometimes', 'nullable'],
            // The console sends a branch's week as `hours`, the name the read returns.
            'hours' => ['sometimes', 'nullable', 'array'],
            'hours.*' => ['sometimes', 'nullable'],
            'city' => ['sometimes', 'nullable', 'string', 'max:120'],
            'country_code' => ['sometimes', 'string', 'size:2'],
            'timezone' => ['sometimes', 'string', 'max:64'],
            'status' => ['sometimes', 'in:active,suspended,closed'],
            'is_primary' => ['sometimes', 'boolean'],
            // The branch's pin on the map: both or neither, which the table's own
            // CHECK also enforces. The web console is the only place that sets it.
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
        ]);

        // `hours` is the console's name for the same column.
        if (! array_key_exists('opening_hours', $data) && array_key_exists('hours', $data)) {
            $data['opening_hours'] = $data['hours'];
        }

        return $this->attempt(function () use ($request, $provider, $branch, $data): JsonResponse {
            $before = $this->snapshot('branches', $provider, $branch, self::BRANCH_COLUMNS);

            $this->catalogue->updateBranch($provider, $branch, $data);

            $after = $this->snapshot('branches', $provider, $branch, self::BRANCH_COLUMNS);

            $this->audit($request, $provider, 'branch.updated', 'branch', $branch, $before, $after);

            return response()->json(['branch_id' => $branch, 'updated' => true]);
        });
    }

    public function storeService(Request $request, string $provider): JsonResponse
    {
        $data = $request->validate([
            'service_code' => ['required', 'string', 'max:40'],
            // The letter every reference of this service starts with. One Latin capital,
            // and not optional: a service without one cannot mint a reference, so the
            // screen asks for it before the service exists.
            'booking_letter' => ['required', 'string', 'size:1', 'regex:/^[A-Za-z]$/'],
            'category_id' => ['nullable', 'uuid'],
            'name_ar' => ['required', 'string', 'max:255'],
            'name_en' => ['required', 'string', 'max:255'],
            'description_ar' => ['nullable', 'string', 'max:2000'],
            'description_en' => ['nullable', 'string', 'max:2000'],
            'default_duration_minutes' => ['required', 'integer', 'min:5', 'max:480'],
            // What the service is, not what it costs: a follow-up is its own
            // classification and never a consultation, and the booking path reads it.
            'kind' => ['nullable', 'in:direct,treatment,followup'],
            'status' => ['nullable', 'in:active,paused,retired'],
        ], [
            'booking_letter.required' => 'الخدمة تحتاج حرفًا: كل حجز عليها يبدأ به. اختر حرفًا واحدًا من A إلى Z.',
            'booking_letter.size' => 'حرف لاتيني واحد فقط.',
            'booking_letter.regex' => 'حرف لاتيني واحد فقط.',
        ]);

        return $this->attempt(function () use ($request, $provider, $data): JsonResponse {
            if ($this->letterIsTaken($provider, $data['booking_letter'] ?? null, null)) {
                return $this->letterTaken();
            }

            $serviceId = $this->catalogue->createService($provider, $data);

            $this->audit($request, $provider, 'service.created', 'provider_service', $serviceId, [], $data);

            return response()->json(['service_id' => $serviceId], 201);
        });
    }

    public function updateService(Request $request, string $provider, string $service): JsonResponse
    {
        $data = $request->validate([
            'service_code' => ['sometimes', 'string', 'max:40'],
            // Changing the letter is allowed; clearing it is not, because a service with
            // no letter cannot mint a reference for the bookings the desk takes.
            'booking_letter' => ['sometimes', 'required', 'string', 'size:1', 'regex:/^[A-Za-z]$/'],
            'category_id' => ['sometimes', 'nullable', 'uuid'],
            'name_ar' => ['sometimes', 'string', 'max:255'],
            'name_en' => ['sometimes', 'string', 'max:255'],
            'description_ar' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'description_en' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'default_duration_minutes' => ['sometimes', 'integer', 'min:5', 'max:480'],
            'kind' => ['sometimes', 'in:direct,treatment,followup'],
            'status' => ['sometimes', 'in:active,paused,retired'],
        ]);

        return $this->attempt(function () use ($request, $provider, $service, $data): JsonResponse {
            if ($this->letterIsTaken($provider, $data['booking_letter'] ?? null, $service)) {
                return $this->letterTaken();
            }

            $before = $this->snapshot('provider_services', $provider, $service, self::SERVICE_COLUMNS);

            $this->catalogue->updateService($provider, $service, $data);

            $after = $this->snapshot('provider_services', $provider, $service, self::SERVICE_COLUMNS);

            $this->audit($request, $provider, 'service.updated', 'provider_service', $service, $before, $after);

            return response()->json(['service_id' => $service, 'updated' => true]);
        });
    }

    public function storeOffering(Request $request, string $provider): JsonResponse
    {
        $data = $request->validate([
            'branch_id' => ['nullable', 'uuid'],
            'doctor_profile_id' => ['required', 'uuid'],
            'provider_service_id' => ['required', 'uuid'],
            'booking_mode' => ['nullable', 'in:instant,approval'],
            'duration_minutes' => ['required', 'integer', 'min:5', 'max:480'],
            // A price is either a number or deliberately not set yet - never both, and
            // never a missing field standing in for either.
            'price_minor' => ['required_without:price_undetermined', 'nullable', 'integer', 'min:0'],
            'price_undetermined' => ['sometimes', 'boolean'],
            'currency' => ['nullable', 'string', 'size:3'],
            'collection_policy' => ['nullable', 'in:online_required,pay_at_clinic,either'],
            'status' => ['nullable', 'in:active,paused,retired'],
        ]);

        return $this->attempt(function () use ($request, $provider, $data): JsonResponse {
            $offeringId = $this->catalogue->createOffering($provider, $data);

            $this->audit(
                $request,
                $provider,
                'offering.created',
                'offering',
                $offeringId,
                [],
                $data,
                isset($data['branch_id']) && is_string($data['branch_id']) ? $data['branch_id'] : null,
            );

            return response()->json(['offering_id' => $offeringId], 201);
        });
    }

    public function updateOffering(Request $request, string $provider, string $offering): JsonResponse
    {
        $data = $request->validate([
            'branch_id' => ['sometimes', 'nullable', 'uuid'],
            'booking_mode' => ['sometimes', 'in:instant,approval'],
            'duration_minutes' => ['sometimes', 'integer', 'min:5', 'max:480'],
            'price_minor' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'price_undetermined' => ['sometimes', 'boolean'],
            'currency' => ['sometimes', 'string', 'size:3'],
            'collection_policy' => ['sometimes', 'in:online_required,pay_at_clinic,either'],
            'status' => ['sometimes', 'in:active,paused,retired'],
        ]);

        return $this->attempt(function () use ($request, $provider, $offering, $data): JsonResponse {
            $before = $this->snapshot('doctor_service_branches', $provider, $offering, self::OFFERING_COLUMNS);

            $this->catalogue->updateOffering($provider, $offering, $data);

            $after = $this->snapshot('doctor_service_branches', $provider, $offering, self::OFFERING_COLUMNS);

            $this->audit($request, $provider, 'offering.updated', 'offering', $offering, $before, $after);

            return response()->json(['offering_id' => $offering, 'updated' => true]);
        });
    }

    public function publishSchedule(Request $request, string $provider, string $offering): JsonResponse
    {
        $data = $request->validate([
            'timezone' => ['nullable', 'string', 'max:64'],
            'rules' => ['required', 'array', 'min:1'],
            'rules.*.weekday' => ['required', 'integer', 'between:0,6'],
            'rules.*.local_start' => ['required', 'date_format:H:i'],
            'rules.*.local_end' => ['required', 'date_format:H:i'],
            'rules.*.break_start' => ['nullable', 'date_format:H:i'],
            'rules.*.break_end' => ['nullable', 'date_format:H:i'],
            // A day may name its own visit length. Empty means it inherits the doctor's.
            'rules.*.duration_minutes' => ['nullable', 'integer', 'between:5,240'],
            // A day may name how many visits it takes. Empty means the doctor's own cap.
            'rules.*.max_appointments' => ['nullable', 'integer', 'between:1,200'],
        ]);

        /** @var array<int, array<string, mixed>> $rules */
        $rules = $data['rules'];

        // H:i compares correctly as a string, and a rule whose window runs backwards
        // would be refused by the database anyway; this answers with a 422 instead.
        foreach ($rules as $rule) {
            if ((string) $rule['local_end'] <= (string) $rule['local_start']) {
                return response()->json(['reason' => 'rule_window_invalid'], 422);
            }
        }

        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $this->attempt(function () use ($request, $provider, $offering, $user, $data, $rules): JsonResponse {
            $result = $this->catalogue->publishSchedule(
                $provider,
                $offering,
                $user->id,
                (string) ($data['timezone'] ?? 'Africa/Cairo'),
                $rules,
            );

            // The rules themselves are the change, so they go in the entry: a schedule
            // that was republished is only explicable with what it was republished to.
            $this->audit($request, $provider, 'schedule.published', 'offering', $offering, [], [
                'timezone' => (string) ($data['timezone'] ?? 'Africa/Cairo'),
                'rules' => $rules,
            ]);

            return response()->json($result, 201);
        });
    }

    /**
     * A doctor's week in a branch, with no service behind it.
     *
     * Opening hours belong to the doctor in a branch; the services he takes on there are a
     * separate question, and a new doctor has none yet. Refusing the week until a service
     * exists is what kept a clinic from ever reaching the screen that needs it.
     */
    public function publishDoctorWeek(Request $request, string $provider, string $doctor, string $branch): JsonResponse
    {
        $data = $request->validate([
            'timezone' => ['nullable', 'string', 'max:64'],
            'rules' => ['required', 'array', 'min:1'],
            'rules.*.weekday' => ['required', 'integer', 'between:0,6'],
            'rules.*.local_start' => ['required', 'date_format:H:i'],
            'rules.*.local_end' => ['required', 'date_format:H:i'],
            'rules.*.break_start' => ['nullable', 'date_format:H:i'],
            'rules.*.break_end' => ['nullable', 'date_format:H:i'],
            'rules.*.duration_minutes' => ['nullable', 'integer', 'between:5,240'],
            // A day may name how many visits it takes. Empty means the doctor's own cap.
            'rules.*.max_appointments' => ['nullable', 'integer', 'between:1,200'],
        ]);

        /** @var array<int, array<string, mixed>> $rules */
        $rules = $data['rules'];

        foreach ($rules as $rule) {
            if ((string) $rule['local_end'] <= (string) $rule['local_start']) {
                return response()->json(['reason' => 'rule_window_invalid'], 422);
            }
        }

        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $this->attempt(function () use ($request, $provider, $doctor, $branch, $user, $data, $rules): JsonResponse {
            $result = $this->catalogue->publishWeek(
                $provider,
                $doctor,
                null,
                $branch,
                $user->id,
                (string) ($data['timezone'] ?? 'Africa/Cairo'),
                $rules,
            );

            $this->audit($request, $provider, 'schedule.published', 'doctor', $doctor, [], [
                'branch_id' => $branch,
                'timezone' => (string) ($data['timezone'] ?? 'Africa/Cairo'),
                'rules' => $rules,
            ]);

            return response()->json($result, 201);
        });
    }

    public function generateSlots(Request $request, string $provider, string $offering): JsonResponse
    {
        $data = $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        return $this->attempt(function () use ($request, $provider, $offering, $data): JsonResponse {
            $result = $this->catalogue->generateSlots($provider, $offering, (string) $data['from'], (string) $data['to']);

            $this->audit($request, $provider, 'slots.generated', 'offering', $offering, [], [
                'from' => (string) $data['from'],
                'to' => (string) $data['to'],
                'result' => $result,
            ]);

            return response()->json($result);
        });
    }

    /** The branch fields an audit entry keeps. */
    private const BRANCH_COLUMNS = ['code', 'name', 'address_line', 'city', 'country_code', 'timezone', 'status', 'latitude', 'longitude'];

    /** The service fields an audit entry keeps. */
    private const SERVICE_COLUMNS = ['service_code', 'booking_letter', 'kind', 'name_ar', 'name_en', 'default_duration_minutes', 'status'];

    /** The offering fields an audit entry keeps. */
    private const OFFERING_COLUMNS = [
        'branch_id', 'booking_mode', 'duration_minutes', 'price_minor', 'currency', 'collection_policy', 'status',
    ];

    /**
     * One row's audited columns, read live. Empty when the row is already gone, which
     * is what a delete looks like from here.
     *
     * @param  array<int, string>  $columns
     * @return array<string, mixed>
     */
    private function snapshot(string $table, string $providerId, string $id, array $columns): array
    {
        $row = DB::table($table)->where('provider_id', $providerId)->where('id', $id)->first($columns);

        return $row === null ? [] : (array) $row;
    }

    /**
     * The catalogue also serves the reads the app already had; this keeps the new
     * writes next to them.
     */
    public function indexBranches(string $provider): JsonResponse
    {
        $branches = DB::table('branches')
            ->where('provider_id', $provider)
            ->orderBy('code')
            ->get(['id', 'provider_id', 'code', 'name', 'address_line', 'city', 'phone', 'opening_hours', 'latitude', 'longitude', 'timezone', 'status', 'is_primary']);

        return response()->json([
            'data' => $branches->map(static fn (object $row): array => BranchProfile::public($row))->all(),
        ]);
    }

    /**
     * Everything the app's screens read about a centre in one answer.
     *
     * The screens ask once: services, their categories, the specialities a doctor can be
     * filed under, the doctors who work here and the branches. Each part is the same
     * answer its own endpoint gives, so the app and a single-purpose client can never
     * disagree about a row.
     */
    public function catalogue(Request $request, string $provider): JsonResponse
    {
        $branches = $this->indexBranches($provider)->getData(true);
        $categories = $this->indexCategories($provider)->getData(true);
        $specialties = app(MarketplaceController::class)->specialties($provider)->getData(true);
        $services = app(CatalogueController::class)->index($provider)->getData(true);

        // A doctor's own facts travel with the doctor: the speciality the centre filed
        // them under, the licence the platform recorded, and the face a patient sees.
        // The affiliation's speciality wins; the profile's own text is the fallback for a
        // doctor added before the centre kept a list of specialities.
        $doctors = DB::table('doctor_affiliations as a')
            ->join('doctor_profiles as d', 'd.id', '=', 'a.doctor_profile_id')
            ->join('users as u', 'u.id', '=', 'd.user_id')
            ->leftJoin('specialties as sp', function ($join) use ($provider): void {
                $join->on('sp.id', '=', 'a.specialty_id')->where('sp.provider_id', '=', $provider);
            })
            ->where('a.provider_id', $provider)
            ->where('a.status', 'active')
            ->orderBy('u.name')
            ->get([
                'd.id',
                'd.reference',
                // The branch the centre filed this doctor under; null means the doctor
                // works at every branch, which is how a provider-wide affiliation reads.
                'a.branch_id',
                'u.name',
                'd.license_number',
                'd.license_authority',
                'd.specialty',
                'd.verification_status',
                'sp.name as specialty_name',
            ])
            ->map(static function (object $row): array {
                /** @var array<string, mixed> $doctor */
                $doctor = (array) $row;
                $specialty = $doctor['specialty_name'] ?? $doctor['specialty'] ?? null;

                return [
                    'id' => (string) $doctor['id'],
                    // The number the address reads; null on a row older than the column.
                    'reference' => $doctor['reference'] === null ? null : (int) $doctor['reference'],
                    'branch_id' => $doctor['branch_id'] === null ? null : (string) $doctor['branch_id'],
                    'name' => (string) $doctor['name'],
                    'specialty' => is_string($specialty) && $specialty !== '' ? $specialty : null,
                    'license' => is_string($doctor['license_number'] ?? null) ? (string) $doctor['license_number'] : null,
                    'license_authority' => is_string($doctor['license_authority'] ?? null) ? (string) $doctor['license_authority'] : null,
                    'verification_status' => is_string($doctor['verification_status'] ?? null) ? (string) $doctor['verification_status'] : null,
                    'photo_url' => DoctorPhoto::urlFor((string) $doctor['id']),
                ];
            })
            ->all();

        // The branch the console picked narrows the doctors to the ones the centre sells
        // there: the list said «خدمة واحدة · فرعان» while the filter changed nothing,
        // because no endpoint read the branch at all. A branch that is not this centre's
        // answers with no doctors rather than with everybody.
        $branchId = $request->query('branch_id');
        $branchId = is_string($branchId) && $branchId !== '' ? $branchId : null;

        if ($branchId !== null) {
            $atBranch = DB::table('doctor_service_branches')
                ->where('provider_id', $provider)
                ->where('branch_id', $branchId)
                ->where('status', 'active')
                ->pluck('doctor_profile_id')
                ->map(static fn ($one): string => (string) $one)
                ->all();

            $doctors = array_values(array_filter(
                $doctors,
                static fn (array $doctor): bool => in_array($doctor['id'], $atBranch, true),
            ));
        }

        // The prices follow the same branch as the doctors: an offering is a doctor, a
        // service and a branch, so a branch's page shows what that branch charges.
        $offerings = $services['offerings'] ?? [];

        if ($branchId !== null) {
            $offerings = array_values(array_filter(
                $offerings,
                static fn (array $offering): bool => ($offering['branch_id'] ?? null) === $branchId,
            ));
        }

        // Whether each doctor has a week at all, so the desk can see who is still being
        // set up instead of wondering why a doctor it added never appears to a patient.
        // Informational: nothing is refused on it, and setting the hours clears it.
        $publishedWeeks = DB::table('doctor_schedules')
            ->where('provider_id', $provider)
            ->where('status', 'published')
            ->when($branchId !== null, static fn ($query) => $query->where('branch_id', $branchId))
            ->get(['doctor_profile_id', 'offering_id']);

        $weeksByDoctor = [];
        $weeksByOffering = [];

        foreach ($publishedWeeks as $week) {
            /** @var array<string, mixed> $one */
            $one = (array) $week;

            if ($one['doctor_profile_id'] !== null) {
                $weeksByDoctor[(string) $one['doctor_profile_id']] = true;
            }

            if ($one['offering_id'] !== null) {
                $weeksByOffering[(string) $one['offering_id']] = true;
            }
        }

        $offeringsByDoctor = [];

        foreach (DB::table('doctor_service_branches')
            ->where('provider_id', $provider)
            ->when($branchId !== null, static fn ($query) => $query->where('branch_id', $branchId))
            ->get(['id', 'doctor_profile_id']) as $row) {
            /** @var array<string, mixed> $one */
            $one = (array) $row;
            $offeringsByDoctor[(string) $one['doctor_profile_id']][] = (string) $one['id'];
        }

        $doctors = array_map(static function (array $doctor) use ($weeksByDoctor, $weeksByOffering, $offeringsByDoctor): array {
            $has = isset($weeksByDoctor[$doctor['id']]);

            foreach ($offeringsByDoctor[$doctor['id']] ?? [] as $offeringId) {
                if (isset($weeksByOffering[$offeringId])) {
                    $has = true;
                    break;
                }
            }

            $doctor['has_schedule'] = $has;

            return $doctor;
        }, $doctors);

        return response()->json([
            'branch_id' => $branchId,
            'services' => $services['services'] ?? [],
            // The prices: every offering is what a service costs with one doctor at one
            // branch. Without them the screen drew services with no price and the doctor
            // form had nothing to fill.
            'offerings' => $offerings,
            'categories' => $categories['data'] ?? [],
            'specialties' => $specialties['data'] ?? [],
            'doctors' => $doctors,
            'branches' => $branches['data'] ?? [],
            // Whether the centre has published any doctor's week. The first-run panel on
            // the day's screen asked the person to set a week and had no way to tell that
            // one was already set, so it asked for ever.
            'has_week' => DB::table('doctor_schedules')
                ->where('provider_id', $provider)
                ->where('status', 'published')
                ->exists(),
        ]);
    }

    /**
     * A speciality of the clinic's own list.
     *
     * The list is the centre's: a doctor is filed under one of these names, and the
     * patient app shows the name beside the doctor. An empty list leaves the doctor form
     * with nothing to choose, so making one is part of that screen rather than an
     * operator's job.
     */
    public function storeSpecialty(Request $request, string $provider): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
        ]);

        $name = trim((string) $data['name']);

        $exists = DB::table('specialties')
            ->where('provider_id', $provider)
            ->where('name', $name)
            ->exists();

        if ($exists) {
            return response()->json(['reason' => 'specialty_exists', 'message' => 'هذا التخصص موجود بالفعل.'], 422);
        }

        $id = (string) Str::uuid();
        $now = now();

        DB::table('specialties')->insert([
            'id' => $id,
            'provider_id' => $provider,
            'name' => $name,
            'sort_order' => (int) DB::table('specialties')->where('provider_id', $provider)->count(),
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->audit($request, $provider, 'specialty.created', 'specialty', $id, [], ['name' => $name]);

        return response()->json(['specialty' => ['id' => $id, 'name' => $name]], 201);
    }

    /**
     * The clinic's whole speciality list, for the screen that manages it.
     *
     * The marketplace's own read answers only the active names, because a patient is
     * choosing; this one answers every row with how many doctors sit under it, so a
     * manager can see what a delete would touch before pressing it.
     */
    public function indexSpecialties(string $provider): JsonResponse
    {
        $rows = DB::table('specialties as sp')
            ->leftJoin('doctor_affiliations as a', function ($join) use ($provider): void {
                $join->on('a.specialty_id', '=', 'sp.id')->where('a.provider_id', '=', $provider);
            })
            ->where('sp.provider_id', $provider)
            ->groupBy('sp.id', 'sp.name', 'sp.sort_order', 'sp.is_active')
            ->orderBy('sp.sort_order')
            ->orderBy('sp.name')
            ->get([
                'sp.id',
                'sp.name',
                'sp.sort_order',
                'sp.is_active',
                DB::raw('COUNT(a.id) as doctors_count'),
            ]);

        // The pictures, in one query for the list: the screen shows what the app draws.
        $photos = SpecialtyPhoto::urlsFor(array_map(
            static fn (object $row): string => (string) ((array) $row)['id'],
            $rows->all(),
        ));

        return response()->json([
            'data' => $rows->map(static fn (object $row): array => [
                'id' => (string) ((array) $row)['id'],
                'name' => (string) ((array) $row)['name'],
                'sort_order' => (int) ((array) $row)['sort_order'],
                'is_active' => (bool) ((array) $row)['is_active'],
                'doctors_count' => (int) ((array) $row)['doctors_count'],
                'photo_url' => $photos[(string) ((array) $row)['id']] ?? null,
            ])->all(),
        ]);
    }

    /**
     * Renaming a speciality, switching it off, or moving it in the list.
     *
     * A switched-off speciality disappears from the lists a new doctor is filed from, and
     * keeps the doctors already under it: the row is the record of a decision, not a
     * label a toggle may erase.
     */
    public function updateSpecialty(Request $request, string $provider, string $specialty): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'min:2', 'max:120'],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:1000'],
        ]);

        $exists = DB::table('specialties')
            ->where('provider_id', $provider)
            ->where('id', $specialty)
            ->exists();

        if (! $exists) {
            return response()->json(['reason' => 'specialty_not_found'], 404);
        }

        if (isset($data['name'])) {
            $name = trim((string) $data['name']);
            $taken = DB::table('specialties')
                ->where('provider_id', $provider)
                ->where('id', '<>', $specialty)
                ->where('name', $name)
                ->exists();

            if ($taken) {
                return response()->json(['reason' => 'specialty_exists', 'message' => 'هذا التخصص موجود بالفعل.'], 422);
            }

            $data['name'] = $name;
        }

        if ($data === []) {
            return response()->json(['reason' => 'nothing_to_change'], 422);
        }

        $before = (array) DB::table('specialties')->where('id', $specialty)->first(['name', 'is_active', 'sort_order']);

        DB::table('specialties')->where('provider_id', $provider)->where('id', $specialty)->update($data + ['updated_at' => now()]);

        $after = (array) DB::table('specialties')->where('id', $specialty)->first(['name', 'is_active', 'sort_order']);

        $this->audit($request, $provider, 'specialty.updated', 'specialty', $specialty, $before, $after);

        return response()->json(['specialty_id' => $specialty, 'updated' => true]);
    }

    /**
     * Removing a speciality from the clinic's list.
     *
     * Only when nobody is filed under it: a doctor whose speciality row vanished would be
     * a doctor the patient app cannot place, so the answer names the count and leaves the
     * row. A speciality that is merely out of use is switched off, not deleted.
     */
    public function destroySpecialty(Request $request, string $provider, string $specialty): JsonResponse
    {
        $exists = DB::table('specialties')
            ->where('provider_id', $provider)
            ->where('id', $specialty)
            ->exists();

        if (! $exists) {
            return response()->json(['reason' => 'specialty_not_found'], 404);
        }

        $inUse = DB::table('doctor_affiliations')
            ->where('provider_id', $provider)
            ->where('specialty_id', $specialty)
            ->count();

        if ($inUse > 0) {
            return response()->json([
                'reason' => 'specialty_in_use',
                'doctors_count' => $inUse,
                'message' => 'هذا التخصص مسجّل على '.$inUse.' طبيب. انقلهم إلى تخصص آخر أو أوقف التخصص بدلًا من حذفه.',
            ], 422);
        }

        DB::table('specialties')->where('provider_id', $provider)->where('id', $specialty)->delete();

        $this->audit($request, $provider, 'specialty.deleted', 'specialty', $specialty, [], []);

        return response()->json(['specialty_id' => $specialty, 'deleted' => true]);
    }

    public function indexCategories(string $provider): JsonResponse
    {
        $categories = DB::table('service_categories as c')
            ->leftJoin('provider_services as s', function ($join): void {
                $join->on('s.category_id', '=', 'c.id')->where('s.status', '=', 'active');
            })
            ->where('c.provider_id', $provider)
            ->where('c.is_active', true)
            ->groupBy('c.id', 'c.name', 'c.sort_order')
            ->orderBy('c.sort_order')
            ->orderBy('c.name')
            ->get([
                'c.id',
                'c.name',
                'c.sort_order',
                DB::raw('COUNT(s.id) as services_count'),
            ]);

        return response()->json([
            'data' => $categories->map(static fn (object $row): array => [
                'id' => (string) ((array) $row)['id'],
                'name' => (string) ((array) $row)['name'],
                'sort_order' => (int) ((array) $row)['sort_order'],
                'services_count' => (int) ((array) $row)['services_count'],
            ])->all(),
        ]);
    }

    public function storeCategory(Request $request, string $provider): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        return $this->attempt(function () use ($request, $provider, $data): JsonResponse {
            $categoryId = $this->catalogue->createCategory($provider, $data);

            $this->audit($request, $provider, 'service_category.created', 'service_category', $categoryId, [], $data);

            return response()->json(['category_id' => $categoryId], 201);
        });
    }

    public function updateCategory(Request $request, string $provider, string $category): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:120'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:1000'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        return $this->attempt(function () use ($request, $provider, $category, $data): JsonResponse {
            $this->catalogue->updateCategory($provider, $category, $data);

            $this->audit($request, $provider, 'service_category.updated', 'service_category', $category, [], $data);

            return response()->json(['category_id' => $category, 'updated' => true]);
        });
    }

    /**
     * Whether another service of this centre already mints references with this letter.
     *
     * The database refuses it too - the unique index is the rule, not this check - but a
     * sentence the manager can act on beats a constraint violation.
     */
    private function letterIsTaken(string $providerId, mixed $letter, ?string $exceptServiceId): bool
    {
        if ($letter === null || trim((string) $letter) === '') {
            return false;
        }

        return DB::table('provider_services')
            ->where('provider_id', $providerId)
            ->where('booking_letter', strtoupper(trim((string) $letter)))
            ->when($exceptServiceId !== null, static fn ($query) => $query->where('id', '!=', $exceptServiceId))
            ->exists();
    }

    private function letterTaken(): JsonResponse
    {
        return response()->json([
            'reason' => 'letter_taken',
            'message' => 'هذا الحرف مستخدم لخدمة أخرى. اختر حرفًا غيره.',
        ], 422);
    }

    private function attempt(callable $work): JsonResponse
    {
        try {
            return $work();
        } catch (WeekOverlapException $exception) {
            // The week is refused with the branch and the hour it clashes with, so the
            // person who wrote it can see what to change without reading the whole week.
            return response()->json($exception->context(), 422);
        } catch (InvalidArgumentException $exception) {
            $reason = $exception->getMessage();
            $status = str_ends_with($reason, '_not_found') ? 404 : 422;

            return response()->json(['reason' => $reason], $status);
        }
    }
}
