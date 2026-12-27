<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Booking\BranchTime;
use App\Http\Controllers\Controller;
use App\Http\Requests\MarketplaceAvailabilityRequest;
use App\Pricing\Offers;
use App\Scheduling\Availability;
use App\Scheduling\DoctorWeekScope;
use App\Support\BranchProfile;
use App\Support\Branding;
use App\Support\ServicePhoto;
use App\Support\SpecialtyPhoto;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The public marketplace, as seen by a signed-in patient.
 *
 * No provider membership is needed here — a patient is not a member of the clinic
 * they book at — so these routes carry authentication only. What they never do is
 * show a provider that is not active: a suspended provider is a 404, not a hidden
 * row with partial data.
 */
final class MarketplaceController extends Controller
{
    public function providers(Request $request): JsonResponse
    {
        $perPage = min(50, max(1, (int) $request->query('per_page', '20')));

        $page = DB::table('providers')
            ->where('status', 'active')
            ->orderBy('display_name')
            ->paginate($perPage);

        // One query for every branch on the page, not one per clinic: a patient needs
        // the street, the phone and the hours before they can go anywhere.
        $providerIds = array_map(
            static fn (object $row): string => (string) ((array) $row)['id'],
            $page->items(),
        );

        $branchesByProvider = [];

        if ($providerIds !== []) {
            $branchRows = DB::table('branches')
                ->whereIn('provider_id', $providerIds)
                ->where('status', 'active')
                ->orderBy('code')
                ->get();

            foreach ($branchRows as $branchRow) {
                /** @var array<string, mixed> $branch */
                $branch = (array) $branchRow;
                $branchesByProvider[(string) $branch['provider_id']][] = BranchProfile::public($branchRow);
            }
        }

        return response()->json([
            'data' => array_map(static function (object $row) use ($branchesByProvider): array {
                /** @var array<string, mixed> $provider */
                $provider = (array) $row;

                $branches = $branchesByProvider[(string) $provider['id']] ?? [];
                $nearest = $branches[0] ?? [];

                return [
                    'id' => (string) $provider['id'],
                    'display_name' => (string) $provider['display_name'],
                    'provider_type' => (string) $provider['provider_type'],
                    'country_code' => (string) $provider['country_code'],
                    'default_currency' => (string) $provider['default_currency'],
                    // The first branch answers the flat fields; the list carries all of
                    // them, so a clinic with two doors is not flattened into one.
                    'address' => $nearest['address'] ?? null,
                    'phone' => $nearest['phone'] ?? null,
                    'opening_hours' => $nearest['opening_hours'] ?? null,
                    // The centre's own logo, versioned by its bytes, so the app draws the
                    // clinic's mark without a second request to find out where it is.
                    'logo_url' => Branding::logoUrl((string) $provider['id']),
                    'branches' => $branches,
                ];
            }, $page->items()),
            'meta' => [
                'total' => $page->total(),
                'per_page' => $page->perPage(),
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
            ],
        ]);
    }

    public function offerings(string $provider): JsonResponse
    {
        $this->assertActiveProvider($provider);

        // The category a service sits in, by name: a patient reads «تقويم», not an id.
        $categoryNames = DB::table('service_categories')
            ->where('provider_id', $provider)
            ->pluck('name', 'id');

        // The chips themselves, in the order the clinic put them in. Sent with the
        // services so the screen is one request: an app that has to fetch them
        // separately ends up drawing only "all".
        $categories = DB::table('service_categories')
            ->where('provider_id', $provider)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['id', 'name', 'sort_order'])
            ->map(static function (object $row): array {
                /** @var array<string, mixed> $category */
                $category = (array) $row;

                return [
                    'id' => (string) $category['id'],
                    'name' => (string) $category['name'],
                    'sort_order' => (int) $category['sort_order'],
                ];
            })
            ->values()
            ->all();

        // The category each service sits in, by id: an offering carries the chip it
        // belongs to, so the app can filter without a second request.
        $categoryByService = DB::table('provider_services')
            ->where('provider_id', $provider)
            ->pluck('category_id', 'id');

        // Only a direct service is bookable from the marketplace: a treatment is reached
        // through the doctor's plan, and a follow-up hangs off a visit that already exists.
        $services = DB::table('provider_services')
            ->where('provider_id', $provider)
            ->where('status', 'active')
            ->where('kind', 'direct')
            ->orderBy('name_en')
            ->get()
            ->map(static function (object $row) use ($categoryNames): array {
                /** @var array<string, mixed> $service */
                $service = (array) $row;
                $categoryId = $service['category_id'] === null ? null : (string) $service['category_id'];

                return [
                    'id' => (string) $service['id'],
                    'name_ar' => (string) $service['name_ar'],
                    'name_en' => (string) $service['name_en'],
                    'default_duration_minutes' => (int) $service['default_duration_minutes'],
                    'category_id' => $categoryId,
                    'category' => $categoryId === null ? null : ($categoryNames[$categoryId] ?? null),
                    // Said out loud, so a client never has to infer it from the list it
                    // happens to receive.
                    'kind' => (string) $service['kind'],
                    // The clinic's own picture for the service, or null when it has not
                    // given one: the app draws its own shape then.
                    'photo_url' => ServicePhoto::urlFor((string) $service['id']),
                ];
            });

        // Names, not just ids: a patient chooses a doctor by name and by face, and the
        // branch is where they will go. None of it is clinical.
        $doctors = DB::table('doctor_profiles as d')
            ->join('users as u', 'u.id', '=', 'd.user_id')
            ->whereIn('d.id', DB::table('doctor_service_branches')
                ->where('provider_id', $provider)
                ->where('status', 'active')
                ->pluck('doctor_profile_id'))
            ->get(['d.id', 'u.name', 'd.specialty', 'd.gender', 'd.bio', 'd.photo_url', 'd.card_color'])
            ->map(static function (object $row): array {
                /** @var array<string, mixed> $doctor */
                $doctor = (array) $row;
                // One picture, two names: the app reads avatar_url, the web reads
                // photo_url, and neither should have to know about the other.
                $doctor['avatar_url'] = $doctor['photo_url'] ?? null;

                return $doctor;
            })
            ->keyBy('id');

        // The speciality the clinic filed this doctor under. The affiliation is the row
        // the manager typed when the doctor joined, so its name is what the patient
        // reads; the profile's own `specialty` column is free text nobody fills.
        /** @var array<string, string> $specialtyByDoctor */
        $specialtyByDoctor = [];

        $affiliationRows = DB::table('doctor_affiliations as a')
            ->join('specialties as sp', 'sp.id', '=', 'a.specialty_id')
            ->where('a.provider_id', $provider)
            ->where('a.status', 'active')
            ->where('a.verification_status', 'verified')
            ->orderBy('sp.sort_order')
            ->orderBy('sp.name')
            ->get(['a.doctor_profile_id', 'sp.name']);

        foreach ($affiliationRows as $affiliationRow) {
            /** @var array<string, mixed> $data */
            $data = (array) $affiliationRow;
            $specialtyByDoctor[(string) $data['doctor_profile_id']] ??= (string) $data['name'];
        }

        $branchRows = DB::table('branches')
            ->where('provider_id', $provider)
            ->get();

        $branches = [];

        foreach ($branchRows as $branchRow) {
            /** @var array<string, mixed> $branch */
            $branch = (array) $branchRow;
            $branches[(string) $branch['id']] = BranchProfile::public($branchRow);
        }

        // A treatment is not sold from the list: a doctor opens it after an examination.
        // Listing it here would offer a patient a button that the booking path refuses.
        $directServices = DB::table('provider_services')
            ->where('provider_id', $provider)
            ->where('kind', 'direct')
            ->pluck('id')
            ->all();

        // The service's own name, once for the whole page. A row that names only the
        // service's id leaves the booking form with nothing to print, and the patient
        // chooses «خدمة» - a generic word where the filling they came for should be.
        $serviceRows = DB::table('provider_services')
            ->where('provider_id', $provider)
            ->get(['id', 'name_ar', 'name_en']);

        $serviceNames = [];

        foreach ($serviceRows as $serviceRow) {
            /** @var array<string, mixed> $service */
            $service = (array) $serviceRow;
            $serviceNames[(string) $service['id']] = [
                'ar' => $service['name_ar'] === null ? null : (string) $service['name_ar'],
                'en' => $service['name_en'] === null ? null : (string) $service['name_en'],
            ];
        }

        // One question for the whole page: is any offer live here at all? The common
        // answer is no, and then no row costs a query. When one is live, the rule stays
        // where it already lives - Offers::best - instead of being copied into a read.
        $hasLiveOffer = DB::table('price_offers')
            ->where('provider_id', $provider)
            ->where('status', 'active')
            ->where('starts_at', '<=', now()->utc()->toDateTimeString())
            ->where('ends_at', '>', now()->utc()->toDateTimeString())
            ->exists();

        $offerings = DB::table('doctor_service_branches')
            ->where('provider_id', $provider)
            ->where('status', 'active')
            ->whereIn('provider_service_id', $directServices)
            ->orderBy('created_at')
            ->get()
            ->map(function (object $row) use ($doctors, $branches, $categoryByService, $categoryNames, $specialtyByDoctor, $serviceNames, $hasLiveOffer, $provider): array {
                /** @var array<string, mixed> $offering */
                $offering = (array) $row;

                $doctorId = (string) $offering['doctor_profile_id'];
                $branchId = $offering['branch_id'] === null ? null : (string) $offering['branch_id'];

                $serviceId = (string) $offering['provider_service_id'];
                $categoryId = $categoryByService[$serviceId] ?? null;
                $categoryId = $categoryId === null ? null : (string) $categoryId;

                /** @var array<string, mixed>|null $doctor */
                $doctor = $doctors[$doctorId] ?? null;

                $names = $serviceNames[$serviceId] ?? ['ar' => null, 'en' => null];

                return [
                    'id' => (string) $offering['id'],
                    'service_id' => (string) $offering['provider_service_id'],
                    // The three keys the console and the app already read, in the order
                    // they prefer them: Arabic, then English, then whichever exists.
                    'service_name_ar' => $names['ar'],
                    'service_name_en' => $names['en'],
                    'service_name' => $names['ar'] ?? $names['en'],
                    'kind' => 'direct',
                    'category_id' => $categoryId,
                    'category' => $categoryId === null ? null : ($categoryNames[$categoryId] ?? null),
                    'doctor_profile_id' => (string) $offering['doctor_profile_id'],
                    'branch_id' => $offering['branch_id'] === null ? null : (string) $offering['branch_id'],
                    'booking_mode' => (string) $offering['booking_mode'],
                    'duration_minutes' => (int) $offering['duration_minutes'],
                    // Undetermined is null, not zero: the app draws «يُحدد لاحقاً».
                    'price_minor' => $offering['price_minor'] === null ? null : (int) $offering['price_minor'],
                    // An offer is shown as an offer: the price the centre published
                    // stays the price, and what the patient pays is the offer's number.
                    'offer' => $hasLiveOffer
                        ? app(Offers::class)->shape(
                            $provider,
                            $offering['price_minor'] === null ? null : (int) $offering['price_minor'],
                            (string) $offering['provider_service_id'],
                            (string) $offering['doctor_profile_id'],
                            $offering['branch_id'] === null ? null : (string) $offering['branch_id'],
                        )
                        : null,
                    'currency' => (string) $offering['currency'],
                    'collection_policy' => (string) $offering['collection_policy'],
                    'doctor_name' => $doctor['name'] ?? null,
                    'doctor_specialty' => $specialtyByDoctor[$doctorId] ?? ($doctor['specialty'] ?? null),
                    // A doctor who has not said is null, and the app draws letters.
                    'doctor_gender' => $doctor['gender'] ?? null,
                    'doctor_bio' => $doctor['bio'] ?? null,
                    'doctor_photo_url' => $doctor['photo_url'] ?? null,
                    'doctor_avatar_url' => $doctor['photo_url'] ?? null,
                    'doctor_card_color' => $doctor['card_color'] ?? null,
                    // The same doctor as one object, for a screen that lists doctors
                    // rather than services: the app should not have to stitch the flat
                    // keys back together.
                    'doctor' => $doctor === null ? null : [
                        'id' => (string) ($doctor['id'] ?? ''),
                        'name' => $doctor['name'] ?? null,
                        'specialty' => $specialtyByDoctor[$doctorId] ?? ($doctor['specialty'] ?? null),
                        'gender' => $doctor['gender'] ?? null,
                        'bio' => $doctor['bio'] ?? null,
                        'photo_url' => $doctor['photo_url'] ?? null,
                        'avatar_url' => $doctor['avatar_url'] ?? null,
                        'card_color' => $doctor['card_color'] ?? null,
                    ],
                    // The picture the clinic gave the service, on the offering itself:
                    // the card a patient taps is a service, and it should look like one.
                    'service_photo_url' => ServicePhoto::urlFor($serviceId),
                    'branch_name' => $branchId === null ? null : ($branches[$branchId]['name'] ?? null),
                    'branch' => $branchId === null ? null : ($branches[$branchId] ?? null),
                ];
            });

        return response()->json([
            'provider_id' => $provider,
            'categories' => $categories,
            'services' => $services,
            'offerings' => $offerings,
        ]);
    }

    /**
     * The centre's categories, with how many services each one holds.
     *
     * A patient browses by category before choosing a service, so the count is part of
     * the answer: an empty category is drawn differently, not hidden.
     */
    public function categories(string $provider): JsonResponse
    {
        $this->assertActiveProvider($provider);

        $categories = DB::table('service_categories as c')
            ->leftJoin('provider_services as s', function ($join): void {
                $join->on('s.category_id', '=', 'c.id')->where('s.status', '=', 'active');
            })
            ->where('c.provider_id', $provider)
            ->where('c.is_active', true)
            ->groupBy('c.id', 'c.name', 'c.sort_order')
            ->orderBy('c.sort_order')
            ->orderBy('c.name')
            ->get(['c.id', 'c.name', 'c.sort_order', DB::raw('COUNT(s.id) as services_count')]);

        return response()->json([
            'data' => $categories->map(static fn (object $row): array => [
                'id' => (string) ((array) $row)['id'],
                'name' => (string) ((array) $row)['name'],
                'sort_order' => (int) ((array) $row)['sort_order'],
                'services_count' => (int) ((array) $row)['services_count'],
            ])->all(),
        ]);
    }

    /**
     * The centre's specialities, with the doctors behind each one.
     *
     * A patient picks a speciality before a doctor, so the count travels with the row:
     * a speciality nobody practises is a door with nothing behind it. Only the centre's
     * active specialities answer, and only an affiliation that is still active counts.
     */
    public function specialties(string $provider): JsonResponse
    {
        $this->assertActiveProvider($provider);

        $rows = DB::table('specialties as sp')
            ->leftJoin('doctor_affiliations as a', function ($join) use ($provider): void {
                $join->on('a.specialty_id', '=', 'sp.id')
                    ->where('a.provider_id', '=', $provider)
                    ->where('a.status', '=', 'active')
                    ->where('a.verification_status', '=', 'verified');
            })
            ->where('sp.provider_id', $provider)
            ->where('sp.is_active', true)
            ->groupBy('sp.id', 'sp.name', 'sp.sort_order')
            ->orderBy('sp.sort_order')
            ->orderBy('sp.name')
            ->get([
                'sp.id',
                'sp.name',
                'sp.sort_order',
                DB::raw('COUNT(DISTINCT a.doctor_profile_id) as doctors_count'),
            ]);

        // The pictures, in one query for the list: the app draws one on each specialty.
        $photos = SpecialtyPhoto::urlsFor(array_map(
            static fn (object $row): string => (string) ((array) $row)['id'],
            $rows->all(),
        ));

        return response()->json([
            'data' => $rows->map(static fn (object $row): array => [
                'id' => (string) ((array) $row)['id'],
                'name' => (string) ((array) $row)['name'],
                'sort_order' => (int) ((array) $row)['sort_order'],
                'doctors_count' => (int) ((array) $row)['doctors_count'],
                'photo_url' => $photos[(string) ((array) $row)['id']] ?? null,
            ])->all(),
        ]);
    }

    /**
     * The branches of one centre, for the patient choosing where to go.
     *
     * Same shape as the catalogue's own branches answer, because it is the same branch:
     * a patient reads the address, the phone and the hours, and nothing that belongs to
     * the centre's staff.
     */
    public function branches(string $provider): JsonResponse
    {
        $this->assertActiveProvider($provider);

        $rows = DB::table('branches')
            ->where('provider_id', $provider)
            ->orderBy('name')
            ->get();

        return response()->json([
            'data' => $rows->map(static fn (object $row): array => BranchProfile::public($row))->all(),
        ]);
    }

    public function availability(
        MarketplaceAvailabilityRequest $request,
        Availability $availability,
        string $offering,
    ): JsonResponse {
        $record = DB::table('doctor_service_branches')->where('id', $offering)->first();

        if ($record === null) {
            throw new NotFoundHttpException(__('errors.not_found.offering'));
        }

        /** @var array<string, mixed> $row */
        $row = (array) $record;
        $providerId = (string) $row['provider_id'];

        $this->assertActiveProvider($providerId);

        $timezone = $row['branch_id'] === null
            ? $this->scheduleTimezone($providerId, $offering)
            : BranchTime::timezone($providerId, (string) $row['branch_id']);

        $from = CarbonImmutable::createFromFormat('Y-m-d', $request->from(), $timezone)?->startOfDay()->utc();
        $to = CarbonImmutable::createFromFormat('Y-m-d', $request->to(), $timezone)?->endOfDay()->utc();

        abort_if($from === null || $to === null, 422);

        $doctorName = DB::table('doctor_profiles as d')
            ->join('users as u', 'u.id', '=', 'd.user_id')
            ->where('d.id', (string) $row['doctor_profile_id'])
            ->value('u.name');

        $branchId = $row['branch_id'] === null ? null : (string) $row['branch_id'];
        $branchName = $branchId === null
            ? null
            : DB::table('branches')->where('id', $branchId)->value('name');

        // Every slot the published week holds, each with its own state. `slots` stays the
        // bookable ones so a client that only books keeps working; `unavailable_slots`
        // carries the rest with the machine-readable reason, so nobody has to guess why
        // a time cannot be taken.
        $times = $availability->timesFor($providerId, $offering, $from, $to);

        $place = static fn (array $slot): array => $slot + [
            'branch_id' => $branchId,
            'branch_name' => $branchName === null ? null : (string) $branchName,
        ];

        $slots = $times->where('state', Availability::STATE_AVAILABLE)->map($place)->values()->all();
        $unavailable = $times->where('state', '!=', Availability::STATE_AVAILABLE)->map($place)->values()->all();

        // The times a patient must not be offered, said as such: the booking screen
        // draws them darkened, so a day that is full reads as full instead of empty.
        $taken = $availability->takenFor($providerId, $offering, $from, $to)->values()->all();

        // One instant, one answer. The doctor's grid holds a row per service, so the
        // time a visit took is «booked» through the service it was booked from and
        // «busy» through the others; a patient reading the day must not meet the same
        // hour twice, once as booked and once as unavailable.
        $takenInstants = [];
        foreach ($taken as $busy) {
            $takenInstants[(string) $busy['starts_at']] = true;
        }

        $unavailable = array_values(array_filter(
            $unavailable,
            static fn (array $slot): bool => ! isset($takenInstants[(string) $slot['starts_at']]),
        ));

        return response()->json([
            'offering_id' => $offering,
            'doctor_name' => $doctorName === null ? null : (string) $doctorName,
            'branch_id' => $branchId,
            'branch_name' => $branchName === null ? null : (string) $branchName,
            'timezone' => $timezone,
            'from' => $request->from(),
            'to' => $request->to(),
            'slots' => $slots,
            'taken' => $taken,
            'unavailable_slots' => $unavailable,
            // An empty calendar has two causes, and they are not the same thing to a
            // patient: a week that was never published for this service, and a week
            // that is published and full. The app must not guess from an empty list.
            'has_schedule' => $this->hasSchedule($providerId, $offering),
        ]);
    }

    /** Whether this offering has a published week at all, whatever it holds. */
    private function hasSchedule(string $providerId, string $offeringId): bool
    {
        $offering = DB::table('doctor_service_branches')
            ->where('provider_id', $providerId)
            ->where('id', $offeringId)
            ->first(['doctor_profile_id', 'branch_id']);

        if ($offering === null) {
            return false;
        }

        /** @var array<string, mixed> $offeringRow */
        $offeringRow = (array) $offering;

        // The week is the doctor's in the branch: a doctor who published one has it for
        // every service he offers there, and his week in another branch is not this one.
        return DoctorWeekScope::published(
            $providerId,
            (string) ($offeringRow['doctor_profile_id'] ?? ''),
            $offeringId,
            (string) ($offeringRow['branch_id'] ?? ''),
        ) !== null;
    }

    private function assertActiveProvider(string $providerId): void
    {
        $exists = DB::table('providers')
            ->where('id', $providerId)
            ->where('status', 'active')
            ->exists();

        abort_unless($exists, 404);
    }

    private function scheduleTimezone(string $providerId, string $offeringId): string
    {
        $offering = DB::table('doctor_service_branches')
            ->where('provider_id', $providerId)
            ->where('id', $offeringId)
            ->first(['doctor_profile_id', 'branch_id']);

        if ($offering === null) {
            return 'Africa/Cairo';
        }

        /** @var array<string, mixed> $offeringRow */
        $offeringRow = (array) $offering;

        $week = DoctorWeekScope::published(
            $providerId,
            (string) ($offeringRow['doctor_profile_id'] ?? ''),
            $offeringId,
            (string) ($offeringRow['branch_id'] ?? ''),
        );

        $timezone = $week === null ? '' : (string) $week['timezone'];

        return $timezone !== '' ? $timezone : 'Africa/Cairo';
    }
}
