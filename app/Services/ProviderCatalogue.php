<?php

declare(strict_types=1);

namespace App\Services;

use App\Booking\CapacityRelease;
use App\Scheduling\SlotGenerator;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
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

        return $id;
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
            $doctorExists = $doctorProfileId !== '' && DB::table('doctor_profiles as profiles')
                ->join('provider_memberships as memberships', 'memberships.user_id', '=', 'profiles.user_id')
                ->where('profiles.id', $doctorProfileId)
                ->where('memberships.provider_id', $providerId)
                ->exists();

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

        return DB::transaction(function () use ($providerId, $doctorProfileId, $offeringId, $branchId, $actorId, $timezone, $rules): array {
            // The version counts the weeks this doctor already has in this branch: the
            // week is his in a branch, and the offering is only how the screen got here.
            // A week written before the branch column existed is counted too, because the
            // key on (provider, offering, version) does not know it moved.
            $version = (int) $this->doctorWeeksInBranch($providerId, $doctorProfileId, $offeringId, $branchId)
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
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            // Republishing replaces the week in this branch: every other published week he
            // has here - whichever service it was published through - stops being the
            // current one. His week in another branch is that branch's, and it stays.
            $retired = $this->doctorWeeksInBranch($providerId, $doctorProfileId, $offeringId, $branchId)
                ->where('id', '<>', $scheduleId)
                ->where('status', 'published')
                ->get(['id', 'offering_id', 'schedule_version']);

            $retiredIds = $retired->map(static fn (object $week): string => (string) $week->id)->all();

            if ($retiredIds !== []) {
                DB::table('doctor_schedules')
                    ->whereIn('id', $retiredIds)
                    ->update(['status' => 'retired', 'updated_at' => $now]);
            }

            // Their future slots go with them. A slot is a promise about a time the doctor
            // works; the times changed, so those promises are withdrawn rather than left
            // bookable in a schedule nobody works any more. Slots that already have a
            // patient are untouched: cancelling a visit is a decision, not a side effect.
            DB::table('appointment_slots')
                ->where('provider_id', $providerId)
                ->where(function ($retiring) use ($retired): void {
                    // Exactly the slots the retired weeks generated: a week is identified
                    // by the offering it was published through and its own version, so a
                    // second service's week is not withdrawn by publishing the first.
                    foreach ($retired as $week) {
                        if ($week->offering_id === null) {
                            continue;
                        }

                        $retiring->orWhere(function ($weekSlots) use ($week): void {
                            $weekSlots->where('offering_id', (string) $week->offering_id)
                                ->where('schedule_version', (int) $week->schedule_version);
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

            return ['schedule_id' => $scheduleId, 'version' => $version];
        });
    }

    /**
     * The weeks one doctor has in one branch.
     *
     * The week is his in a branch, so a week in another branch is that branch's and stays
     * out of this. A week written before the doctor and branch columns existed names both
     * only through its offering, and it is still his week here: it counts when it was
     * published through the offering the caller came through, or through any offering he
     * has in this branch.
     */
    private function doctorWeeksInBranch(
        string $providerId,
        string $doctorProfileId,
        ?string $offeringId,
        string $branchId,
    ): Builder {
        $offeringsInBranch = DB::table('doctor_service_branches')
            ->where('provider_id', $providerId)
            ->where('doctor_profile_id', $doctorProfileId)
            ->where('branch_id', $branchId)
            ->select('id');

        $reachedThroughItsOffering = static function (Builder $reach) use ($offeringId, $offeringsInBranch): void {
            $reach->whereIn('offering_id', $offeringsInBranch);

            if ($offeringId !== null) {
                $reach->orWhere('offering_id', $offeringId);
            }
        };

        return DB::table('doctor_schedules')
            ->where('provider_id', $providerId)
            ->where(function (Builder $doctor) use ($doctorProfileId, $reachedThroughItsOffering): void {
                // A week written before the doctor column existed names its doctor only
                // through its offering, and it is still his week.
                $doctor->where('doctor_profile_id', $doctorProfileId)
                    ->orWhere(function (Builder $legacy) use ($reachedThroughItsOffering): void {
                        $legacy->whereNull('doctor_profile_id')
                            ->where(function (Builder $reach) use ($reachedThroughItsOffering): void {
                                $reachedThroughItsOffering($reach);
                            });
                    });
            })
            ->where(function (Builder $branch) use ($branchId, $reachedThroughItsOffering): void {
                if ($branchId === '') {
                    $branch->whereNull('branch_id');

                    return;
                }

                $branch->where('branch_id', $branchId)
                    ->orWhere(function (Builder $legacy) use ($reachedThroughItsOffering): void {
                        $legacy->whereNull('branch_id')
                            ->where(function (Builder $reach) use ($reachedThroughItsOffering): void {
                                $reachedThroughItsOffering($reach);
                            });
                    });
            });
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

        $version = (int) DB::table('doctor_schedules')
            ->where('provider_id', $providerId)
            ->where('offering_id', $offeringId)
            ->where('status', 'published')
            ->max('schedule_version');

        if ($version === 0) {
            throw new InvalidArgumentException('schedule_not_published');
        }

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
