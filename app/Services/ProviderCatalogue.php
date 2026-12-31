<?php

declare(strict_types=1);

namespace App\Services;

use App\Booking\BranchTime;
use App\Booking\CapacityRelease;
use App\Scheduling\DoctorWeekScope;
use App\Scheduling\SlotGenerator;
use App\Scheduling\WeekOverlapException;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * The clinic's own catalogue: branches, services, offerings, a doctor's schedule and
 * the slots generated from it.
 *
 * Every write is scoped by provider id, and every reference the client sends (a
 * branch, a service, a doctor) is checked against the same provider before it is
 * used, so an id from another tenant is a 404 rather than a cross-tenant write.
 */
final class ProviderCatalogue
{
    public function __construct(private readonly SlotGenerator $generator) {}

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function createBranch(string $providerId, array $attributes): string
    {
        $id = (string) Str::uuid();
        $now = now();
        $pin = self::pin($attributes['latitude'] ?? null, $attributes['longitude'] ?? null);

        DB::table('branches')->insert([
            'id' => $id,
            'provider_id' => $providerId,
            'code' => strtoupper((string) $attributes['code']),
            'is_primary' => false,
            'name' => (string) $attributes['name'],
            'address_line' => $attributes['address_line'] ?? null,
            'phone' => $attributes['phone'] ?? null,
            'opening_hours' => isset($attributes['opening_hours'])
                ? (string) json_encode($attributes['opening_hours'], JSON_UNESCAPED_UNICODE)
                : null,
            'city' => $attributes['city'] ?? null,
            'country_code' => strtoupper((string) ($attributes['country_code'] ?? 'EG')),
            'timezone' => (string) ($attributes['timezone'] ?? 'Africa/Cairo'),
            'status' => (string) ($attributes['status'] ?? 'active'),
            'latitude' => $pin[0],
            'longitude' => $pin[1],
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        if (($attributes['is_primary'] ?? false) === true) {
            $this->makePrimary($providerId, $id);
        }

        // A branch sells what the centre sells. The services are the centre's and the
        // price is the doctor's, so a new branch opens with the same rows as the main
        // one instead of an empty catalogue nobody remembers to fill.
        $this->inheritOfferings($providerId, $id);

        return $id;
    }

    /**
     * Copy the centre's offerings into a branch that has none.
     *
     * The source is the main branch: it is the one the centre keeps complete. The copy
     * carries the doctor, the service and the numbers, and nothing about the week - a
     * doctor appears in a branch when he has a published week there, not because a row
     * exists.
     */
    private function inheritOfferings(string $providerId, string $branchId): void
    {
        $source = DB::table('branches')
            ->where('provider_id', $providerId)
            ->where('id', '<>', $branchId)
            ->orderByDesc('is_primary')
            ->orderBy('created_at')
            ->value('id');

        if (! is_string($source) || $source === '') {
            return;
        }

        $rows = DB::table('doctor_service_branches')
            ->where('provider_id', $providerId)
            ->where('branch_id', $source)
            ->where('status', 'active')
            ->get(['doctor_profile_id', 'provider_service_id', 'booking_mode', 'duration_minutes', 'price_minor', 'currency', 'collection_policy']);

        foreach ($rows as $row) {
            /** @var array<string, mixed> $one */
            $one = (array) $row;

            // A branch is where a doctor is placed, not where the catalogue happens to
            // reach: a doctor the centre assigned to one branch does not start working in
            // a new one because it opened.
            $scope = $this->doctorBranches($providerId, (string) $one['doctor_profile_id']);

            if ($scope !== null && ! in_array($branchId, $scope, true)) {
                continue;
            }

            $exists = DB::table('doctor_service_branches')
                ->where('provider_id', $providerId)
                ->where('branch_id', $branchId)
                ->where('doctor_profile_id', (string) $one['doctor_profile_id'])
                ->where('provider_service_id', (string) $one['provider_service_id'])
                ->exists();

            if ($exists) {
                continue;
            }

            $now = now();

            DB::table('doctor_service_branches')->insert([
                'id' => (string) Str::uuid(),
                'provider_id' => $providerId,
                'branch_id' => $branchId,
                'doctor_profile_id' => (string) $one['doctor_profile_id'],
                'provider_service_id' => (string) $one['provider_service_id'],
                'booking_mode' => (string) $one['booking_mode'],
                'duration_minutes' => (int) $one['duration_minutes'],
                'price_minor' => $one['price_minor'] === null ? null : (int) $one['price_minor'],
                'currency' => (string) $one['currency'],
                'collection_policy' => (string) $one['collection_policy'],
                'status' => 'active',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    /**
     * The branches a doctor is assigned to, or null when he works in all of them.
     *
     * The assignment is the one the centre typed in the doctor's own settings, held as
     * the membership's branch-scoped grants. A doctor with no branch-scoped grant and a
     * provider-wide one works everywhere; a doctor with no grant at all is not placed
     * anywhere, and a new branch is not where he starts working.
     *
     * @return array<int, string>|null
     */
    private function doctorBranches(string $providerId, string $doctorProfileId): ?array
    {
        $userId = DB::table('doctor_profiles')->where('id', $doctorProfileId)->value('user_id');

        if (! is_string($userId) || $userId === '') {
            return [];
        }

        $memberships = DB::table('provider_memberships')
            ->where('provider_id', $providerId)
            ->where('user_id', $userId)
            ->where('status', 'active')
            ->pluck('id')
            ->map(static fn ($id): string => (string) $id)
            ->all();

        if ($memberships === []) {
            return [];
        }

        $wide = false;
        $scoped = [];

        foreach (['provider_capability_assignments', 'provider_role_assignments'] as $table) {
            $rows = DB::table($table)
                ->where('provider_id', $providerId)
                ->whereIn('membership_id', $memberships)
                ->where('status', 'active')
                ->whereNull('revoked_at')
                ->get(['branch_id']);

            foreach ($rows as $row) {
                $branchId = ((array) $row)['branch_id'];

                if ($branchId === null) {
                    $wide = true;

                    continue;
                }

                $scoped[(string) $branchId] = true;
            }
        }

        if ($wide) {
            return null;
        }

        return array_keys($scoped);
    }

    /**
     * The same doctor and service in the centre's other branches.
     *
     * One price, one duration: the row a manager edits is the centre's, and a second
     * branch is the same arrangement rather than a second negotiation.
     */
    private function mirrorToBranches(string $providerId, string $offeringId): void
    {
        $row = DB::table('doctor_service_branches')
            ->where('provider_id', $providerId)
            ->where('id', $offeringId)
            ->first(['doctor_profile_id', 'provider_service_id', 'branch_id', 'booking_mode', 'duration_minutes', 'price_minor', 'currency', 'collection_policy', 'status']);

        if ($row === null) {
            return;
        }

        /** @var array<string, mixed> $source */
        $source = (array) $row;

        $branches = DB::table('branches')
            ->where('provider_id', $providerId)
            ->where('status', 'active')
            ->when(
                is_string($source['branch_id'] ?? null),
                static fn ($query) => $query->where('id', '<>', (string) $source['branch_id']),
            )
            ->pluck('id');

        $scope = $this->doctorBranches($providerId, (string) $source['doctor_profile_id']);

        foreach ($branches as $branchId) {
            if ($scope !== null && ! in_array((string) $branchId, $scope, true)) {
                continue;
            }

            $exists = DB::table('doctor_service_branches')
                ->where('provider_id', $providerId)
                ->where('branch_id', (string) $branchId)
                ->where('doctor_profile_id', (string) $source['doctor_profile_id'])
                ->where('provider_service_id', (string) $source['provider_service_id'])
                ->exists();

            if ($exists) {
                continue;
            }

            $now = now();

            DB::table('doctor_service_branches')->insert([
                'id' => (string) Str::uuid(),
                'provider_id' => $providerId,
                'branch_id' => (string) $branchId,
                'doctor_profile_id' => (string) $source['doctor_profile_id'],
                'provider_service_id' => (string) $source['provider_service_id'],
                'booking_mode' => (string) $source['booking_mode'],
                'duration_minutes' => (int) $source['duration_minutes'],
                'price_minor' => $source['price_minor'] === null ? null : (int) $source['price_minor'],
                'currency' => (string) $source['currency'],
                'collection_policy' => (string) $source['collection_policy'],
                'status' => (string) $source['status'],
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    /**
     * A branch's coordinates, as the table wants them: both, or neither.
     *
     * A latitude without a longitude is not a place, and the table refuses it, so a
     * half-sent pin is no pin at all.
     *
     * @return array{0: float|null, 1: float|null}
     */
    private static function pin(mixed $latitude, mixed $longitude): array
    {
        if ($latitude === null || $longitude === null || $latitude === '' || $longitude === '') {
            return [null, null];
        }

        return [(float) $latitude, (float) $longitude];
    }

    /**
     * Make one branch the centre's main one, and no other.
     *
     * A second "main" is not a fact a centre can have: the flag moves rather than being
     * added, in one statement per direction, so two writes racing each other cannot leave
     * the centre with two.
     */
    private function makePrimary(string $providerId, string $branchId): void
    {
        DB::table('branches')
            ->where('provider_id', $providerId)
            ->where('id', '!=', $branchId)
            ->where('is_primary', true)
            ->update(['is_primary' => false, 'updated_at' => now()]);

        DB::table('branches')
            ->where('provider_id', $providerId)
            ->where('id', $branchId)
            ->update(['is_primary' => true, 'updated_at' => now()]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function updateBranch(string $providerId, string $branchId, array $attributes): void
    {
        $this->requireBranch($providerId, $branchId);

        $update = array_intersect_key($attributes, array_flip(['name', 'address_line', 'phone', 'city', 'country_code', 'timezone', 'status']));

        if (array_key_exists('opening_hours', $attributes)) {
            $update['opening_hours'] = $attributes['opening_hours'] === null
                ? null
                : (string) json_encode($attributes['opening_hours'], JSON_UNESCAPED_UNICODE);
        }

        if (isset($attributes['code'])) {
            $update['code'] = strtoupper((string) $attributes['code']);
        }

        // A pin is set, moved or cleared from the console. Sending only one half
        // keeps the other where it was, and clearing both empties the pin rather
        // than leaving a branch half-placed.
        if (array_key_exists('latitude', $attributes) || array_key_exists('longitude', $attributes)) {
            $current = DB::table('branches')
                ->where('provider_id', $providerId)
                ->where('id', $branchId)
                ->first(['latitude', 'longitude']);

            $latitude = array_key_exists('latitude', $attributes)
                ? $attributes['latitude']
                : ($current->latitude ?? null);
            $longitude = array_key_exists('longitude', $attributes)
                ? $attributes['longitude']
                : ($current->longitude ?? null);

            [$update['latitude'], $update['longitude']] = self::pin($latitude, $longitude);
        }

        if (($attributes['is_primary'] ?? null) === true) {
            $this->makePrimary($providerId, $branchId);
        }

        if ($update === []) {
            return;
        }

        $update['updated_at'] = now();

        DB::table('branches')->where('provider_id', $providerId)->where('id', $branchId)->update($update);
    }

    /**
     * A category the centre names itself, so a new speciality needs no release.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function createCategory(string $providerId, array $attributes): string
    {
        $id = (string) Str::uuid();
        $now = now();

        DB::table('service_categories')->insert([
            'id' => $id,
            'provider_id' => $providerId,
            'name' => trim((string) $attributes['name']),
            'sort_order' => (int) ($attributes['sort_order'] ?? 0),
            'is_active' => (bool) ($attributes['is_active'] ?? true),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return $id;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function updateCategory(string $providerId, string $categoryId, array $attributes): void
    {
        $update = array_intersect_key($attributes, array_flip(['name', 'sort_order', 'is_active']));

        if ($update === []) {
            return;
        }

        if (array_key_exists('name', $update)) {
            $update['name'] = trim((string) $update['name']);
        }

        $update['updated_at'] = now();

        DB::table('service_categories')
            ->where('provider_id', $providerId)
            ->where('id', $categoryId)
            ->update($update);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function createService(string $providerId, array $attributes): string
    {
        $id = (string) Str::uuid();
        $now = now();

        DB::table('provider_services')->insert([
            'id' => $id,
            'provider_id' => $providerId,
            'service_code' => strtoupper((string) $attributes['service_code']),
            // The letter a booking of this service starts with: the centre's own choice,
            // unique per centre in the database.
            'booking_letter' => self::letter($attributes['booking_letter'] ?? null),
            'category_id' => $attributes['category_id'] ?? null,
            // What the service is: asked for directly, opened by a doctor on a plan,
            // or the optional follow-up charge.
            'kind' => (string) ($attributes['kind'] ?? 'direct'),
            'default_sessions' => isset($attributes['default_sessions']) ? (int) $attributes['default_sessions'] : null,
            'list_price_minor' => isset($attributes['list_price_minor']) ? (int) $attributes['list_price_minor'] : null,
            'currency' => strtoupper((string) ($attributes['currency'] ?? 'EGP')),
            'name_ar' => (string) $attributes['name_ar'],
            'name_en' => (string) $attributes['name_en'],
            'description_ar' => $attributes['description_ar'] ?? null,
            'description_en' => $attributes['description_en'] ?? null,
            'default_duration_minutes' => (int) $attributes['default_duration_minutes'],
            'status' => (string) ($attributes['status'] ?? 'active'),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        if (($attributes['is_primary'] ?? false) === true) {
            $this->makePrimary($providerId, $id);
        }

        return $id;
    }

    /** One Latin capital, upper case, or nothing: the reference is read aloud. */
    private static function letter(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $letter = strtoupper(trim((string) $value));

        return $letter === '' ? null : $letter;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function updateService(string $providerId, string $serviceId, array $attributes): void
    {
        $exists = DB::table('provider_services')->where('provider_id', $providerId)->where('id', $serviceId)->exists();

        if ($exists === false) {
            throw new InvalidArgumentException('service_not_found');
        }

        $update = array_intersect_key($attributes, array_flip([
            'name_ar', 'name_en', 'description_ar', 'description_en', 'default_duration_minutes', 'status',
            'kind', 'default_sessions', 'list_price_minor', 'currency',
        ]));

        if (array_key_exists('booking_letter', $attributes)) {
            $update['booking_letter'] = self::letter($attributes['booking_letter']);
        }

        if (isset($update['currency'])) {
            $update['currency'] = strtoupper((string) $update['currency']);
        }

        if (isset($attributes['service_code'])) {
            $update['service_code'] = strtoupper((string) $attributes['service_code']);
        }

        if ($update === []) {
            return;
        }

        $update['updated_at'] = now();

        DB::table('provider_services')->where('provider_id', $providerId)->where('id', $serviceId)->update($update);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function createOffering(string $providerId, array $attributes): string
    {
        $branchId = $attributes['branch_id'] ?? null;

        if (is_string($branchId) && $branchId !== '') {
            $this->requireBranch($providerId, $branchId);
        } else {
            $branchId = null;
        }

        $this->requireService($providerId, (string) $attributes['provider_service_id']);
        $this->requireDoctor($providerId, (string) $attributes['doctor_profile_id']);
        $this->refuseRetiredBookingMode($attributes['booking_mode'] ?? null);
        $this->refuseOnlineCollection($attributes['collection_policy'] ?? null);

        // The same doctor, service and branch is one offering, however many times the
        // catalogue is asked for it. A seeder that runs twice, a manager who presses the
        // button twice, two workers racing: the unique key decides, and the row that
        // already exists is the answer instead of a second copy of it.
        $existing = DB::table('doctor_service_branches')
            ->where('provider_id', $providerId)
            ->where('doctor_profile_id', (string) $attributes['doctor_profile_id'])
            ->where('provider_service_id', (string) $attributes['provider_service_id'])
            ->where('branch_id', $branchId)
            ->value('id');

        if (is_string($existing)) {
            // The link is already there. Ticking it again with new numbers is how a
            // manager brings a service back after switching it off, so the row takes
            // the numbers it was just given and returns to active instead of staying
            // dormant and answering with an id nothing visible changed.
            DB::table('doctor_service_branches')->where('provider_id', $providerId)->where('id', $existing)->update([
                'booking_mode' => (string) ($attributes['booking_mode'] ?? 'instant'),
                'duration_minutes' => (int) $attributes['duration_minutes'],
                // Undetermined stays null: a zero would say the visit is free.
                'price_minor' => $attributes['price_minor'] === null ? null : (int) $attributes['price_minor'],
                'currency' => strtoupper((string) ($attributes['currency'] ?? 'EGP')),
                'collection_policy' => (string) ($attributes['collection_policy'] ?? 'pay_at_clinic'),
                'status' => 'active',
                'updated_at' => now(),
            ]);

            return $existing;
        }

        $id = (string) Str::uuid();
        $now = now();

        DB::table('doctor_service_branches')->insert([
            'id' => $id,
            'provider_id' => $providerId,
            'branch_id' => $branchId,
            'doctor_profile_id' => (string) $attributes['doctor_profile_id'],
            'provider_service_id' => (string) $attributes['provider_service_id'],
            'booking_mode' => (string) ($attributes['booking_mode'] ?? 'instant'),
            'duration_minutes' => (int) $attributes['duration_minutes'],
            'price_minor' => $attributes['price_minor'] === null ? null : (int) $attributes['price_minor'],
            'currency' => strtoupper((string) ($attributes['currency'] ?? 'EGP')),
            'collection_policy' => (string) ($attributes['collection_policy'] ?? 'pay_at_clinic'),
            'status' => (string) ($attributes['status'] ?? 'active'),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        // The service is the centre's and the price is the doctor's, so the row is not
        // this branch's private arrangement: it opens in the centre's other branches too.
        $this->mirrorToBranches($providerId, $id);

        if (($attributes['is_primary'] ?? false) === true) {
            $this->makePrimary($providerId, $id);
        }

        return $id;
    }

    /**
     * Every booking is confirmed on the spot: the clinic does not approve bookings
     * any more, so an offering cannot ask for it.
     */
    private function refuseRetiredBookingMode(mixed $bookingMode): void
    {
        if ($bookingMode === 'approval') {
            throw new InvalidArgumentException('approval_mode_retired');
        }
    }

    /**
     * Online collection needs a patient payment route, which does not exist yet:
     * until it does, an offering can only collect at the clinic.
     */
    private function refuseOnlineCollection(mixed $collectionPolicy): void
    {
        if ($collectionPolicy === 'online_required') {
            throw new InvalidArgumentException('online_collection_not_available');
        }
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function updateOffering(string $providerId, string $offeringId, array $attributes): void
    {
        $this->requireOffering($providerId, $offeringId);

        $this->refuseRetiredBookingMode($attributes['booking_mode'] ?? null);
        $this->refuseOnlineCollection($attributes['collection_policy'] ?? null);

        $update = array_intersect_key($attributes, array_flip([
            'booking_mode', 'duration_minutes', 'price_minor', 'collection_policy', 'status',
        ]));

        if (isset($attributes['currency'])) {
            $update['currency'] = strtoupper((string) $attributes['currency']);
        }

        if (array_key_exists('branch_id', $attributes) && $attributes['branch_id'] !== null) {
            $this->requireBranch($providerId, (string) $attributes['branch_id']);
            $update['branch_id'] = (string) $attributes['branch_id'];
        }

        if ($update === []) {
            return;
        }

        $update['updated_at'] = now();

        DB::table('doctor_service_branches')->where('provider_id', $providerId)->where('id', $offeringId)->update($update);

        // One price, one duration: the row the manager edited is the centre's, and a
        // second branch is the same arrangement. Editing it in one branch and leaving
        // the others on yesterday's number is how a centre ends up with two prices for
        // the same visit.
        $this->propagateNumbers($providerId, $offeringId);
    }

    /**
     * Copy an edited offering's numbers to the same doctor and service in other branches.
     *
     * Only the numbers: the branch, the status and the collection policy stay each row's
     * own, because a branch may be switched off while the centre keeps selling there.
     */
    private function propagateNumbers(string $providerId, string $offeringId): void
    {
        $row = DB::table('doctor_service_branches')
            ->where('provider_id', $providerId)
            ->where('id', $offeringId)
            ->first(['doctor_profile_id', 'provider_service_id', 'duration_minutes', 'price_minor', 'currency']);

        if ($row === null) {
            return;
        }

        /** @var array<string, mixed> $source */
        $source = (array) $row;

        DB::table('doctor_service_branches')
            ->where('provider_id', $providerId)
            ->where('doctor_profile_id', (string) $source['doctor_profile_id'])
            ->where('provider_service_id', (string) $source['provider_service_id'])
            ->where('id', '<>', $offeringId)
            ->update([
                'duration_minutes' => (int) $source['duration_minutes'],
                'price_minor' => $source['price_minor'] === null ? null : (int) $source['price_minor'],
                'currency' => (string) $source['currency'],
                'updated_at' => now(),
            ]);
    }

    /**
     * Publishes a new schedule version for an offering, replacing its weekly rules.
     *
     * A new version rather than an edit: slots already generated carry the version
     * they came from, so a change never rewrites the past.
     *
     * @param  array<int, array<string, mixed>>  $rules
     * @return array{schedule_id: string, version: int}
     */
    public function publishSchedule(
        string $providerId,
        string $offeringId,
        string $actorId,
        string $timezone,
        array $rules,
        ?string $branchId = null,
    ): array {
        $offering = $this->requireOffering($providerId, $offeringId);

        // The week is kept for a doctor in a branch. The offering is how the screen reached
        // it, and it names the branch when the caller does not.
        return $this->publishWeek(
            $providerId,
            (string) ($offering['doctor_profile_id'] ?? ''),
            $offeringId,
            $branchId ?? (string) ($offering['branch_id'] ?? ''),
            $actorId,
            $timezone,
            $rules,
        );
    }

    /**
     * A doctor's week in one branch.
     *
     * The offering is optional: opening hours are the doctor's in that branch, and the
     * services he takes on there are a separate question. `null` says this week was
     * published for the doctor himself, so it generates no slots of its own.
     *
     * @param  array<int, array<string, mixed>>  $rules
     * @return array{schedule_id: string, version: int}
     */
    public function publishWeek(
        string $providerId,
        string $doctorProfileId,
        ?string $offeringId,
        string $branchId,
        string $actorId,
        string $timezone,
        array $rules,
    ): array {
        // Reached through an offering, the doctor and the branch are already the provider's:
        // the offering was found by provider. Reached directly, nothing has vouched for
        // either of them yet, so both are checked here.
        if ($offeringId === null) {
            // A doctor profile names its person, not its centre: the membership is what says
            // this doctor works here.
            // A doctor profile names its person, not its centre: the membership says this
            // doctor works here, and the affiliation the doctor form records says the same
            // thing from the other side. Either one vouches for him.
            $doctorExists = $doctorProfileId !== '' && (
                DB::table('doctor_profiles as profiles')
                    ->join('provider_memberships as memberships', 'memberships.user_id', '=', 'profiles.user_id')
                    ->where('profiles.id', $doctorProfileId)
                    ->where('memberships.provider_id', $providerId)
                    ->exists()
                || DB::table('doctor_affiliations')
                    ->where('provider_id', $providerId)
                    ->where('doctor_profile_id', $doctorProfileId)
                    ->exists()
            );

            if (! $doctorExists) {
                throw new InvalidArgumentException('doctor_not_found');
            }

            $branchExists = DB::table('branches')
                ->where('id', $branchId)
                ->where('provider_id', $providerId)
                ->exists();

            if (! $branchExists) {
                throw new InvalidArgumentException('branch_not_found');
            }
        }

        if ($rules === []) {
            throw new InvalidArgumentException('schedule_needs_rules');
        }

        // A doctor works in one place at a time: the same hours in another branch are
        // refused before anything is written, so a saved week is never half a week.
        $this->refuseOverlappingWeek($providerId, $doctorProfileId, $offeringId, $branchId, $timezone, $rules);

        return DB::transaction(function () use ($providerId, $doctorProfileId, $offeringId, $branchId, $actorId, $timezone, $rules): array {
            // The version counts the weeks this doctor already has in this branch: the
            // week is his in a branch, and the offering is only how the screen got here.
            // A week written before the branch column existed is counted too, because the
            // key on (provider, offering, version) does not know it moved.
            $version = (int) DoctorWeekScope::inBranch($providerId, $doctorProfileId, $offeringId, $branchId)
                ->max('schedule_version') + 1;

            $scheduleId = (string) Str::uuid();
            $now = now();

            DB::table('doctor_schedules')->insert([
                'id' => $scheduleId,
                'provider_id' => $providerId,
                'offering_id' => $offeringId,
                'branch_id' => $branchId === '' ? null : $branchId,
                // The week is the doctor's: the offering is how the screen reached it,
                // not who owns it. Publishing for any one of his services publishes his
                // week, and the patient sees every service against that one week.
                'doctor_profile_id' => $doctorProfileId,
                'schedule_version' => $version,
                'timezone' => $timezone,
                'status' => 'published',
                'created_by_user_id' => $actorId,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            foreach ($rules as $rule) {
                DB::table('doctor_schedule_rules')->insert([
                    'id' => (string) Str::uuid(),
                    'provider_id' => $providerId,
                    'schedule_id' => $scheduleId,
                    'weekday' => (int) $rule['weekday'],
                    'local_start' => (string) $rule['local_start'],
                    'local_end' => (string) $rule['local_end'],
                    'break_start' => $rule['break_start'] ?? null,
                    'break_end' => $rule['break_end'] ?? null,
                    // Empty means this day inherits the doctor's length; a number is
                    // the clinic saying this day is cut differently.
                    'duration_minutes' => ($rule['duration_minutes'] ?? null) === null
                        ? null
                        : (int) $rule['duration_minutes'],
                    // The day's own number of visits, when the clinic set one. Empty means
                    // the doctor's own cap decides, and a doctor with neither has no cap.
                    'max_appointments' => ($rule['max_appointments'] ?? null) === null
                        ? null
                        : (int) $rule['max_appointments'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            // Republishing replaces the week in this branch: every other published week he
            // has here - whichever service it was published through - stops being the
            // current one. His week in another branch is that branch's, and it stays.
            $retired = DoctorWeekScope::inBranch($providerId, $doctorProfileId, $offeringId, $branchId)
                ->where('id', '<>', $scheduleId)
                ->where('status', 'published')
                ->get(['id', 'offering_id', 'schedule_version']);

            $retiredIds = $retired->map(static fn (object $week): string => (string) $week->id)->all();

            // Nothing retired means nothing to withdraw - and that is the case the
            // guard below is really for. A first week published for a doctor retires
            // no week at all, and the withdrawal query, built from an empty set, loses
            // its only condition: it would reach every open future slot the centre has
            // and cancel the other doctors' weeks along with it. Saving one doctor's
            // hours would empty every other doctor's diary.
            if ($retiredIds !== []) {
                DB::table('doctor_schedules')
                    ->whereIn('id', $retiredIds)
                    ->update(['status' => 'retired', 'updated_at' => $now]);

                // A week this publish withdrew says so on its own record, with the
                // service it belonged to. Without it a service's calendar empties and
                // nothing anywhere says who emptied it or when.
                foreach ($retired as $week) {
                    DB::table('provider_audit_log')->insert([
                        'id' => (string) Str::uuid(),
                        'provider_id' => $providerId,
                        'actor_user_id' => $actorId,
                        'actor_role' => 'provider_supervisor',
                        'action' => 'schedule.retired',
                        'entity_type' => 'doctor_schedule',
                        'entity_id' => (string) $week->id,
                        'branch_id' => $branchId === '' ? null : $branchId,
                        'before_state' => json_encode([
                            'status' => 'published',
                            'schedule_version' => (int) $week->schedule_version,
                            'offering_id' => $week->offering_id,
                        ]),
                        'after_state' => json_encode([
                            'status' => 'retired',
                            'reason' => 'republished',
                            'offering_id' => $week->offering_id,
                            'replaced_by_schedule_id' => $scheduleId,
                        ]),
                        'occurred_at' => $now,
                    ]);
                }
                // Their future slots go with them. A slot is a promise about a time the doctor
                // works; the times changed, so those promises are withdrawn rather than left
                // bookable in a schedule nobody works any more. Slots that already have a
                // patient are untouched: cancelling a visit is a decision, not a side effect.
                DB::table('appointment_slots')
                    ->where('provider_id', $providerId)
                    ->when(
                        $branchId === '',
                        static fn ($slots) => $slots->whereNull('branch_id'),
                        static fn ($slots) => $slots->where('branch_id', $branchId),
                    )
                    ->where(function ($retiring) use ($retired, $doctorProfileId): void {
                        // Exactly the slots the retired weeks generated. A version is the week,
                        // and it is his in this branch: the slots cut from it are his too,
                        // whichever service they were generated for - a week published without
                        // a service still holds the hours those services are sold in.
                        foreach ($retired as $week) {
                            $retiring->orWhere(function ($weekSlots) use ($week, $doctorProfileId): void {
                                $weekSlots->where('schedule_version', (int) $week->schedule_version)
                                    ->where(function ($doctor) use ($doctorProfileId, $week): void {
                                        $doctor->where('doctor_profile_id', $doctorProfileId);

                                        // A slot written before the doctor column existed is
                                        // reached through the offering the week came through.
                                        if ($week->offering_id !== null) {
                                            $doctor->orWhere(function ($legacy) use ($week): void {
                                                $legacy->whereNull('doctor_profile_id')
                                                    ->where('offering_id', (string) $week->offering_id);
                                            });
                                        }
                                    });
                            });
                        }
                    })
                    ->where('status', 'open')
                    ->where('starts_at', '>', $now)
                    ->whereNotExists(function ($query) use ($now): void {
                        $query->select(DB::raw('1'))
                            ->from('appointment_reservations as reservations')
                            ->whereColumn('reservations.slot_id', 'appointment_slots.id')
                            ->whereIn('reservations.state', CapacityRelease::BLOCKING_STATES)
                            // A hold whose deadline has passed is not a reservation any
                            // more; only the sweep has yet to say so. Every level of this
                            // nesting carries the same clock down, because a closure does
                            // not see its parent's variables unless it asks for them: the
                            // innermost comparison was being made against nothing, which
                            // is how a live hold could lose the slot it was standing on.
                            ->where(function ($deadline) use ($now): void {
                                $deadline->where('reservations.state', 'confirmed')
                                    ->orWhere(function ($waiting) use ($now): void {
                                        $waiting->whereIn('reservations.state', CapacityRelease::HOLDING_STATES)
                                            ->where(function ($expiry) use ($now): void {
                                                $expiry->whereNull('reservations.expires_at')
                                                    ->orWhere('reservations.expires_at', '>', $now);
                                            });
                                    });
                            });
                    })
                    ->update(['status' => 'cancelled', 'updated_at' => $now]);
            }

            // Every service he sells here is sold inside the week he just published.
            // A row per service is what a booking needs: the visit takes its service -
            // and its price - from the row it was booked on, so a week generated for
            // one service only would sell every other service under the wrong name.
            $this->generateForEveryOffering($providerId, $doctorProfileId, $branchId, $now);

            return ['schedule_id' => $scheduleId, 'version' => $version];
        });
    }

    /**
     * Materialises the doctor's published week for every service he sells in the
     * branch, so a week published through one service does not leave the others
     * without times.
     */
    private function generateForEveryOffering(
        string $providerId,
        string $doctorProfileId,
        string $branchId,
        CarbonInterface $now,
    ): void {
        // Only what he actually sells here: a service the centre retired is not on
        // sale, and a week generated for it would leave rows nobody can book.
        $offerings = DB::table('doctor_service_branches')
            ->where('provider_id', $providerId)
            ->where('doctor_profile_id', $doctorProfileId)
            ->where('status', 'active')
            ->when(
                $branchId === '',
                static fn ($rows) => $rows->whereNull('branch_id'),
                static fn ($rows) => $rows->where('branch_id', $branchId),
            )
            ->pluck('id');

        $from = $now->copy()->startOfDay()->toDateString();
        $to = $now->copy()->startOfDay()->addWeeks(8)->toDateString();

        foreach ($offerings as $offering) {
            try {
                $this->generateSlots($providerId, (string) $offering, $from, $to);
            } catch (InvalidArgumentException) {
                // A service that cannot be generated is not a reason to lose the week
                // that was just published; the console still offers its own generate.
                continue;
            }
        }
    }

    /**
     * Refuse a week that puts the doctor in two places at once.
     *
     * The branches may keep different clocks, so the comparison is on absolute time: each
     * window becomes the instant it names in its own branch's zone, over a reference week,
     * and two windows clash when those instants overlap. A window that runs past midnight
     * in another zone is caught the same way, because a week is laid out as instants rather
     * than as clock readings.
     *
     * @param  array<int, array<string, mixed>>  $rules
     */
    private function refuseOverlappingWeek(
        string $providerId,
        string $doctorProfileId,
        ?string $offeringId,
        string $branchId,
        string $timezone,
        array $rules,
    ): void {
        // A day written twice is one day, and the second copy would sell the hour twice.
        $incoming = $this->weekInstants($rules, $timezone, '2026-01-04');

        foreach ($incoming as $index => $window) {
            foreach ($incoming as $otherIndex => $other) {
                if ($otherIndex <= $index) {
                    continue;
                }

                if ($window['start']->lessThan($other['end']) && $window['end']->greaterThan($other['start'])) {
                    throw new WeekOverlapException(
                        'week_overlaps_itself',
                        $branchId,
                        $this->branchName($providerId, $branchId),
                        $window['weekday'],
                        $window['from'],
                        $window['to'],
                        $other['from'],
                        $other['to'],
                    );
                }
            }
        }

        // Every published week of this doctor that is not in this branch is another place
        // he is already expected: his week in another branch, and - for a week written
        // before the columns existed - the week he was given through an offering.
        $thisBranch = DoctorWeekScope::inBranch($providerId, $doctorProfileId, $offeringId, $branchId)
            ->pluck('id')
            ->map(static fn (mixed $id): string => (string) $id)
            ->all();

        $elsewhere = DB::table('doctor_schedules')
            ->where('provider_id', $providerId)
            ->where('status', 'published')
            ->when(
                $thisBranch !== [],
                static fn ($weeks) => $weeks->whereNotIn('id', $thisBranch),
            )
            ->where(function ($doctor) use ($providerId, $doctorProfileId): void {
                $doctor->where('doctor_profile_id', $doctorProfileId)
                    ->orWhere(function ($legacy) use ($providerId, $doctorProfileId): void {
                        $legacy->whereNull('doctor_profile_id')->whereIn(
                            'offering_id',
                            DB::table('doctor_service_branches')
                                ->where('provider_id', $providerId)
                                ->where('doctor_profile_id', $doctorProfileId)
                                ->select('id'),
                        );
                    });
            })
            ->get(['id', 'offering_id', 'branch_id', 'schedule_version', 'timezone']);

        if ($elsewhere->isEmpty()) {
            return;
        }

        // One reference week in winter and one in summer: a pair of zones whose offset
        // moves with the season is compared at both ends, not at one of them.
        foreach (['2026-01-04', '2026-07-05'] as $anchor) {
            $incoming = $this->weekInstants($rules, $timezone, $anchor);

            foreach ($elsewhere as $row) {
                /** @var array<string, mixed> $week */
                $week = (array) $row;

                $theirRules = DB::table('doctor_schedule_rules')
                    ->where('provider_id', $providerId)
                    ->where('schedule_id', (string) $week['id'])
                    ->get(['weekday', 'local_start', 'local_end'])
                    ->map(static fn (object $rule): array => (array) $rule)
                    ->all();

                if ($theirRules === []) {
                    continue;
                }

                $theirBranch = (string) ($week['branch_id'] ?? '');
                $theirTimezone = (string) ($week['timezone'] ?? '');

                if ($theirTimezone === '') {
                    $theirTimezone = BranchTime::timezone($providerId, $theirBranch);
                }

                foreach ($this->weekInstants($theirRules, $theirTimezone, $anchor) as $theirs) {
                    foreach ($incoming as $window) {
                        if (! $window['start']->lessThan($theirs['end']) || ! $window['end']->greaterThan($theirs['start'])) {
                            continue;
                        }

                        throw new WeekOverlapException(
                            'week_overlaps_branch',
                            $theirBranch,
                            $this->branchName($providerId, $theirBranch),
                            $theirs['weekday'],
                            $window['from'],
                            $window['to'],
                            $theirs['from'],
                            $theirs['to'],
                        );
                    }
                }
            }
        }
    }

    /**
     * A week's windows as the instants they name, laid over one reference week.
     *
     * @param  array<int, array<string, mixed>>  $rules
     * @return list<array{weekday: int, start: CarbonImmutable, end: CarbonImmutable, from: string, to: string}>
     */
    private function weekInstants(array $rules, string $timezone, string $anchor): array
    {
        $zone = $timezone === '' ? 'Africa/Cairo' : $timezone;
        $first = CarbonImmutable::parse($anchor, $zone)->startOfDay();
        $windows = [];

        foreach ($rules as $rule) {
            $weekday = (int) $rule['weekday'];
            $from = substr((string) $rule['local_start'], 0, 5);
            $to = substr((string) $rule['local_end'], 0, 5);

            // The reference week is laid out from its own weekday, so a rule always lands
            // on the day it names, whichever date the anchor falls on.
            $day = $first->addDays(($weekday - $first->dayOfWeek + 7) % 7);

            $windows[] = [
                'weekday' => $weekday,
                'start' => CarbonImmutable::parse($day->format('Y-m-d').' '.$from, $zone)->utc(),
                'end' => CarbonImmutable::parse($day->format('Y-m-d').' '.$to, $zone)->utc(),
                'from' => $from,
                'to' => $to,
            ];
        }

        return $windows;
    }

    private function branchName(string $providerId, string $branchId): string
    {
        $name = DB::table('branches')
            ->where('provider_id', $providerId)
            ->where('id', $branchId)
            ->value('name');

        return is_string($name) ? $name : '';
    }

    /**
     * Withdraw a doctor's week: nothing more is offered, and nothing already booked moves.
     *
     * The week is the doctor's, so this reaches every week he has whichever service it was
     * published through. The slots those weeks generated stop being bookable from now on;
     * a slot with a patient on it is left alone, because cancelling a visit is a decision
     * about that patient, not a side effect of a doctor stopping.
     *
     * @return array{weeks_retired: int, slots_withdrawn: int}
     */
    public function retireWeek(string $providerId, string $doctorProfileId): array
    {
        return DB::transaction(function () use ($providerId, $doctorProfileId): array {
            $now = now();

            $weeks = DB::table('doctor_schedules')
                ->where('provider_id', $providerId)
                ->where(function ($doctor) use ($providerId, $doctorProfileId): void {
                    // A week written before the doctor column existed names its doctor only
                    // through the offering, and it is still his week to withdraw.
                    $doctor->where('doctor_profile_id', $doctorProfileId)
                        ->orWhere(function ($legacy) use ($providerId, $doctorProfileId): void {
                            $legacy->whereNull('doctor_profile_id')
                                ->whereIn('offering_id', DB::table('doctor_service_branches')
                                    ->where('provider_id', $providerId)
                                    ->where('doctor_profile_id', $doctorProfileId)
                                    ->select('id'));
                        });
                })
                ->where('status', 'published')
                ->get(['id', 'offering_id', 'schedule_version']);

            if ($weeks->isEmpty()) {
                return ['weeks_retired' => 0, 'slots_withdrawn' => 0];
            }

            $ids = $weeks->map(static fn (object $week): string => (string) $week->id)->all();

            DB::table('doctor_schedules')
                ->whereIn('id', $ids)
                ->update(['status' => 'retired', 'updated_at' => $now]);

            $withdrawn = DB::table('appointment_slots')
                ->where('provider_id', $providerId)
                ->where('status', 'open')
                ->where('starts_at', '>', $now)
                ->where(function ($slots) use ($weeks): void {
                    foreach ($weeks as $week) {
                        $slots->orWhere(function ($weekSlots) use ($week): void {
                            $weekSlots->where('offering_id', (string) $week->offering_id)
                                ->where('schedule_version', (int) $week->schedule_version);
                        });
                    }
                })
                ->whereNotExists(function ($query): void {
                    $query->select(DB::raw('1'))
                        ->from('appointments')
                        ->whereColumn('appointments.slot_id', 'appointment_slots.id')
                        ->whereIn('appointments.status', ['confirmed', 'checked_in', 'in_progress', 'completed', 'no_show']);
                })
                ->update(['status' => 'cancelled', 'updated_at' => $now]);

            return ['weeks_retired' => count($ids), 'slots_withdrawn' => (int) $withdrawn];
        });
    }

    /**
     * Materialises slots for a date range from the offering's current schedule.
     * Idempotent: the generator upserts on the natural key.
     *
     * @return array{schedule_version: int, slots_written: int, branch_id: string}
     */
    public function generateSlots(string $providerId, string $offeringId, string $from, string $to): array
    {
        $offering = $this->requireOffering($providerId, $offeringId);

        $branchId = $offering['branch_id'] === null ? null : (string) $offering['branch_id'];

        if ($branchId === null) {
            throw new InvalidArgumentException('offering_needs_a_branch');
        }

        // The week is the doctor's in this branch, so a week published for him without a
        // service still fills every service he takes on here: the offering is what a slot
        // is sold as, not where the hours live.
        $week = DoctorWeekScope::published($providerId, (string) ($offering['doctor_profile_id'] ?? ''), $offeringId, $branchId);

        if ($week === null) {
            throw new InvalidArgumentException('schedule_not_published');
        }

        $version = (int) $week['schedule_version'];

        $written = $this->generator->generate(
            $providerId,
            $offeringId,
            $version,
            $branchId,
            CarbonImmutable::parse($from, 'UTC'),
            CarbonImmutable::parse($to, 'UTC'),
        );

        return ['schedule_version' => $version, 'slots_written' => $written, 'branch_id' => $branchId];
    }

    /**
     * @return array<string, mixed>
     */
    private function requireOffering(string $providerId, string $offeringId): array
    {
        $offering = DB::table('doctor_service_branches')
            ->where('provider_id', $providerId)
            ->where('id', $offeringId)
            ->first();

        if ($offering === null) {
            throw new InvalidArgumentException('offering_not_found');
        }

        /** @var array<string, mixed> $row */
        $row = (array) $offering;

        return $row;
    }

    private function requireBranch(string $providerId, string $branchId): void
    {
        if (DB::table('branches')->where('provider_id', $providerId)->where('id', $branchId)->exists() === false) {
            throw new InvalidArgumentException('branch_not_found');
        }
    }

    private function requireService(string $providerId, string $serviceId): void
    {
        if (DB::table('provider_services')->where('provider_id', $providerId)->where('id', $serviceId)->exists() === false) {
            throw new InvalidArgumentException('service_not_found');
        }
    }

    /**
     * A provider may only sell an offering for a doctor who actually works there.
     *
     * The affiliation row is that link, and it is written when the provider adds the
     * doctor as staff (ProviderStaff::add), so a provider can no longer attach any
     * doctor profile in the country to its own price list.
     */
    private function requireDoctor(string $providerId, string $doctorProfileId): void
    {
        $exists = DB::table('doctor_profiles')->where('id', $doctorProfileId)->exists();

        if ($exists === false) {
            throw new InvalidArgumentException('doctor_not_found');
        }

        $affiliated = DB::table('doctor_affiliations')
            ->where('provider_id', $providerId)
            ->where('doctor_profile_id', $doctorProfileId)
            ->where('status', 'active')
            ->exists();

        if ($affiliated === false) {
            throw new InvalidArgumentException('doctor_not_affiliated');
        }
    }
}
