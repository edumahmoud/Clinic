<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Booking\BranchTime;
use App\Http\Controllers\Controller;
use App\Http\Requests\MarketplaceAvailabilityRequest;
use App\Scheduling\Availability;
use App\Scheduling\DoctorWeekScope;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Where a doctor works, and when he is free.
 *
 * The answer is built from the visits the centre can actually take - the slots its
 * published week holds, put through the same `Availability` service the booking screen
 * uses - and never from the doctor's standing assignment. An assignment says which
 * branches a doctor may work in; only the week says where he is on Thursday at ten.
 *
 * A doctor with no published week is not a doctor with no appointments: he is a doctor
 * whose week the centre has not published, and `has_schedule` says so rather than leaving
 * a patient to read an empty list as a busy one.
 */
final class MarketplaceDoctorController extends Controller
{
    private const DAY_OPEN = 'open';

    private const DAY_FULL = 'fully_booked';

    private const DAY_CLOSED = 'closed';

    private const DAY_UNPUBLISHED = 'no_published_week';

    private const DAY_PAST = 'past';

    public function index(
        MarketplaceAvailabilityRequest $request,
        Availability $availability,
        string $provider,
    ): JsonResponse {
        $this->assertActiveProvider($provider);

        $doctors = DB::table('doctor_profiles as d')
            ->join('users as u', 'u.id', '=', 'd.user_id')
            ->whereIn('d.id', $this->doctorIds($provider))
            ->orderBy('u.name')
            ->get(['d.id', 'u.name', 'd.photo_url']);

        $specialties = $this->specialties($provider);
        $services = $this->services($provider);

        $rows = [];

        foreach ($doctors as $doctor) {
            /** @var array<string, mixed> $record */
            $record = (array) $doctor;
            $doctorId = (string) $record['id'];

            $collected = $this->collect($provider, $doctorId, $request->from(), $request->to(), $availability, $request->branch());

            $rows[] = [
                'id' => $doctorId,
                'name' => (string) $record['name'],
                'specialty' => $specialties[$doctorId] ?? null,
                'photo_url' => $record['photo_url'] === null ? null : (string) $record['photo_url'],
                'has_schedule' => $collected['has_schedule'],
                'branches' => $collected['branches'],
                'next_slot' => $collected['next_slot'],
                'days' => $collected['days'],
                'omitted' => $collected['omitted'],
                'services' => $services[$doctorId] ?? [],
            ];
        }

        return response()->json([
            'provider_id' => $provider,
            'from' => $request->from(),
            'to' => $request->to(),
            'doctors' => $rows,
        ]);
    }

    public function show(
        MarketplaceAvailabilityRequest $request,
        Availability $availability,
        string $doctor,
    ): JsonResponse {
        $record = DB::table('doctor_profiles as d')
            ->join('users as u', 'u.id', '=', 'd.user_id')
            ->where('d.id', $doctor)
            ->first(['d.id', 'u.name', 'd.photo_url']);

        if ($record === null) {
            throw new NotFoundHttpException(__('errors.not_found.doctor'));
        }

        /** @var array<string, mixed> $row */
        $row = (array) $record;

        // The centre is the one that lists this doctor with a service he can be booked
        // for. A doctor whose only rows are retired has no page to show.
        $providerId = DB::table('doctor_service_branches as o')
            ->join('providers as p', 'p.id', '=', 'o.provider_id')
            ->where('o.doctor_profile_id', (string) $row['id'])
            ->where('o.status', 'active')
            ->where('p.status', 'active')
            ->orderBy('p.display_name')
            ->value('o.provider_id');

        if (! is_string($providerId) || $providerId === '') {
            throw new NotFoundHttpException(__('errors.not_found.doctor'));
        }

        $collected = $this->collect($providerId, (string) $row['id'], $request->from(), $request->to(), $availability, $request->branch());
        $specialties = $this->specialties($providerId);

        return response()->json([
            'id' => (string) $row['id'],
            'provider_id' => $providerId,
            'name' => (string) $row['name'],
            'specialty' => $specialties[(string) $row['id']] ?? null,
            'photo_url' => $row['photo_url'] === null ? null : (string) $row['photo_url'],
            'has_schedule' => $collected['has_schedule'],
            'from' => $request->from(),
            'to' => $request->to(),
            'branches' => $collected['branches'],
            'days' => $collected['week'],
            'omitted' => $collected['omitted'],
            'next_slot' => $collected['next_slot'],
        ]);
    }

    /**
     * One doctor's answer, from the weeks he has published.
     *
     * The offerings are the doctor at one branch with one service, and each carries its own
     * week: a time is only offered here if the booking screen would offer it there, which
     * is why this asks `Availability` rather than reading slots directly. A cell that is
     * taken, held or outside the week is still a cell - it is what tells a full day apart
     * from a day the centre never opened.
     *
     * @return array{has_schedule: bool, branches: array<int, array<string, mixed>>, next_slot: array<string, mixed>|null, days: array<int, array<string, mixed>>, week: array<int, array<string, mixed>>, omitted: array<string, int>}
     */
    private function collect(
        string $providerId,
        string $doctorId,
        string $fromDay,
        string $toDay,
        Availability $availability,
        ?string $branchId = null,
    ): array {
        $offerings = DB::table('doctor_service_branches as o')
            ->leftJoin('provider_services as s', 's.id', '=', 'o.provider_service_id')
            ->leftJoin('branches as b', 'b.id', '=', 'o.branch_id')
            ->where('o.provider_id', $providerId)
            ->where('o.doctor_profile_id', $doctorId)
            ->where('o.status', 'active')
            ->when(
                $branchId !== null && $branchId !== '',
                static fn ($query) => $query->where('o.branch_id', $branchId),
            )
            ->get([
                'o.id', 'o.branch_id', 'o.duration_minutes', 'o.price_minor', 'o.currency',
                's.name_ar', 's.name_en', 'b.name as branch_name',
            ]);

        $hasSchedule = false;

        /** @var array<string, array<string, mixed>> $branches */
        $branches = [];
        /** @var array<string, array<string, mixed>> $byDay */
        $byDay = [];
        $nextSlot = null;

        foreach ($offerings as $offering) {
            /** @var array<string, mixed> $one */
            $one = (array) $offering;
            $offeringId = (string) $one['id'];
            $branchId = $one['branch_id'] === null ? null : (string) $one['branch_id'];

            // The week is the doctor's in the branch: published per service row, so the
            // same doctor can have a week in one branch and none in another.
            $week = DoctorWeekScope::published($providerId, $doctorId, $offeringId, $branchId ?? '');

            // No week in this branch means the doctor is not there, whatever the row says:
            // the offering is not a place to send a patient, so it is not offered.
            if ($week === null) {
                continue;
            }

            $timezone = $branchId === null
                ? ($week === null || (string) $week['timezone'] === '' ? 'Africa/Cairo' : (string) $week['timezone'])
                : BranchTime::timezone($providerId, $branchId);

            $from = CarbonImmutable::createFromFormat('Y-m-d', $fromDay, $timezone)?->startOfDay()->utc();
            $to = CarbonImmutable::createFromFormat('Y-m-d', $toDay, $timezone)?->endOfDay()->utc();

            if ($from === null || $to === null) {
                continue;
            }

            $times = $availability->timesFor($providerId, $offeringId, $from, $to);
            $available = $times->where('state', Availability::STATE_AVAILABLE);

            // A published week whose cells were all cancelled is not a week to offer: the
            // rows of a schedule the clinic has retired stay behind as cancelled, and a
            // page that reads them as a schedule says «closed» about a branch that has
            // nothing to do with the doctor any more.
            $hasSchedule = $hasSchedule || $times->isNotEmpty();

            $key = $branchId ?? '';
            $branches[$key] ??= [
                'branch_id' => $branchId,
                'branch_name' => $one['branch_name'] === null ? null : (string) $one['branch_name'],
                'timezone' => $timezone,
                'available_count' => 0,
            ];
            $branches[$key]['available_count'] += $available->count();

            $serviceName = $one['name_ar'] ?? $one['name_en'] ?? null;

            foreach ($available as $slot) {
                /** @var array<string, mixed> $time */
                $time = $slot;
                $start = CarbonImmutable::parse((string) $time['starts_at'], 'UTC');
                $day = $start->setTimezone($timezone)->toDateString();

                $byDay[$day] ??= [
                    'date' => $day,
                    'branch_id' => $branchId,
                    'branch_name' => $branches[$key]['branch_name'],
                    'timezone' => $timezone,
                    'state' => self::DAY_OPEN,
                    'available_count' => 0,
                    'slots' => [],
                ];

                $byDay[$day]['available_count']++;
                $byDay[$day]['slots'][] = [
                    'starts_at' => (string) $time['starts_at'],
                    'ends_at' => (string) $time['ends_at'],
                    'offering_id' => $offeringId,
                    'service_name' => $serviceName === null ? null : (string) $serviceName,
                    'price_minor' => $one['price_minor'] === null ? null : (int) $one['price_minor'],
                    'currency' => (string) $one['currency'],
                    'duration_minutes' => (int) $one['duration_minutes'],
                ];

                if ($nextSlot === null || (string) $time['starts_at'] < $nextSlot['starts_at']) {
                    $nextSlot = [
                        'starts_at' => (string) $time['starts_at'],
                        'ends_at' => (string) $time['ends_at'],
                        'branch_id' => $branchId,
                        'branch_name' => $branches[$key]['branch_name'],
                        'offering_id' => $offeringId,
                        'service_name' => $serviceName === null ? null : (string) $serviceName,
                        'timezone' => $timezone,
                    ];
                }
            }

            // A day that has cells but none of them free is full, not closed - and it is
            // the cells that say so, whether they are booked, held or past their hour.
            foreach ($times as $cell) {
                /** @var array<string, mixed> $time */
                $time = $cell;
                if ($time['state'] === Availability::STATE_AVAILABLE) {
                    continue;
                }

                $day = CarbonImmutable::parse((string) $time['starts_at'], 'UTC')->setTimezone($timezone)->toDateString();
                $byDay[$day] ??= [
                    'date' => $day,
                    'branch_id' => $branchId,
                    'branch_name' => $branches[$key]['branch_name'],
                    'timezone' => $timezone,
                    'state' => self::DAY_FULL,
                    'available_count' => 0,
                    'slots' => [],
                ];
            }
        }

        // Every day in the window is answered, because a day missing from a week reads as
        // a bug rather than as a fact.
        $cursor = CarbonImmutable::createFromFormat('Y-m-d', $fromDay);
        $last = CarbonImmutable::createFromFormat('Y-m-d', $toDay);

        if ($cursor !== null && $last !== null) {
            while ($cursor->lessThanOrEqualTo($last)) {
                $day = $cursor->toDateString();

                if (! isset($byDay[$day])) {
                    $byDay[$day] = [
                        'date' => $day,
                        'branch_id' => null,
                        'branch_name' => null,
                        'timezone' => 'Africa/Cairo',
                        'state' => $hasSchedule ? self::DAY_CLOSED : self::DAY_UNPUBLISHED,
                        'available_count' => 0,
                        'slots' => [],
                    ];
                }

                $cursor = $cursor->addDay();
            }
        }

        ksort($byDay);

        // A day the centre never opened and a day already gone are not days the patient
        // can choose between, so they are not shown at all. They are still counted, so a
        // screen that looks empty has a reason behind it instead of a silence.
        $omitted = [self::DAY_CLOSED => 0, self::DAY_UNPUBLISHED => 0, self::DAY_PAST => 0];
        $visible = [];

        foreach ($byDay as $day => $entry) {
            $today = CarbonImmutable::now((string) $entry['timezone'])->toDateString();

            if ($day < $today) {
                $byDay[$day]['state'] = self::DAY_PAST;
            }

            if ($byDay[$day]['state'] === self::DAY_OPEN) {
                usort($byDay[$day]['slots'], static fn (array $a, array $b): int => $a['starts_at'] <=> $b['starts_at']);
            }

            // A published day with nothing free still shows: «كل مواعيد اليوم محجوزة» is an
            // answer a patient needs, and hiding it would read as a day that does not exist.
            if (in_array($byDay[$day]['state'], [self::DAY_OPEN, self::DAY_FULL], true)) {
                $visible[] = $byDay[$day];
            } else {
                $omitted[$byDay[$day]['state']] = ($omitted[$byDay[$day]['state']] ?? 0) + 1;
            }
        }

        // The list screen wants the count per day; the doctor's own screen wants the
        // times. Both are answered from the same collection.
        $days = array_map(
            static fn (array $entry): array => [
                'date' => $entry['date'],
                'available_count' => $entry['available_count'],
                'state' => $entry['state'],
            ],
            $visible,
        );

        // Two questions, both of them the patient's: is the doctor placed in this branch
        // at all, and is there an hour free there. The catalogue is the centre's and
        // reaches every branch, so the row alone proves nothing - the assignment says
        // where he works and the week says when.
        $placed = $this->doctorBranches($providerId, $doctorId);

        $open = array_values(array_filter(
            $branches,
            static fn (array $branch): bool => (int) $branch['available_count'] > 0
                && ($placed === null || in_array((string) ($branch['branch_id'] ?? ''), $placed, true)),
        ));

        return [
            'has_schedule' => $hasSchedule,
            'branches' => $open,
            'next_slot' => $nextSlot,
            'days' => $days,
            'week' => $visible,
            'omitted' => $omitted,
        ];
    }

    /**
     * The branches a doctor is assigned to, or null when he works in all of them.
     *
     * The assignment is the one the centre typed in the doctor's settings, held as the
     * membership's branch-scoped grants: a provider-wide grant means every branch, a set
     * of branch grants means those, and no grant at all means nowhere.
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

        return $wide ? null : array_keys($scoped);
    }

    /**
     * The doctors the centre actually lists: an active offering, not a user account.
     *
     * @return array<int, string>
     */
    private function doctorIds(string $providerId): array
    {
        $rows = DB::table('doctor_service_branches')
            ->where('provider_id', $providerId)
            ->where('status', 'active')
            ->get(['id', 'doctor_profile_id', 'branch_id']);

        // An offering is a price and a duration; the week is what says the doctor is
        // there. A row at a branch he has never published a week in is not a place a
        // patient can be sent, so it does not put him on the centre's list at all.
        $listed = [];

        foreach ($rows as $row) {
            /** @var array<string, mixed> $one */
            $one = (array) $row;
            $doctorId = (string) $one['doctor_profile_id'];

            if (isset($listed[$doctorId])) {
                continue;
            }

            $week = DoctorWeekScope::published(
                $providerId,
                $doctorId,
                (string) $one['id'],
                (string) ($one['branch_id'] ?? ''),
            );

            if ($week !== null) {
                $listed[$doctorId] = true;
            }
        }

        return array_keys($listed);
    }

    /**
     * @return array<string, string|null>
     */
    private function specialties(string $providerId): array
    {
        $rows = DB::table('doctor_affiliations as a')
            ->join('specialties as sp', 'sp.id', '=', 'a.specialty_id')
            ->where('a.provider_id', $providerId)
            ->where('a.status', 'active')
            ->where('a.verification_status', 'verified')
            ->orderBy('sp.sort_order')
            ->orderBy('sp.name')
            ->get(['a.doctor_profile_id', 'sp.name']);

        $out = [];

        foreach ($rows as $row) {
            /** @var array<string, mixed> $one */
            $one = (array) $row;
            $out[(string) $one['doctor_profile_id']] ??= (string) $one['name'];
        }

        return $out;
    }

    /**
     * What this doctor is offered at: the same offerings the booking screen prices a visit
     * from.
     *
     * @return array<string, array<int, array<string, mixed>>>
     */
    private function services(string $providerId): array
    {
        $rows = DB::table('doctor_service_branches as o')
            ->leftJoin('provider_services as s', 's.id', '=', 'o.provider_service_id')
            ->leftJoin('branches as b', 'b.id', '=', 'o.branch_id')
            ->where('o.provider_id', $providerId)
            ->where('o.status', 'active')
            ->get(['o.id', 'o.doctor_profile_id', 'o.branch_id', 'o.price_minor', 'o.currency', 'o.duration_minutes', 's.name_ar', 's.name_en', 'b.name as branch_name']);

        $out = [];

        foreach ($rows as $row) {
            /** @var array<string, mixed> $one */
            $one = (array) $row;
            $out[(string) $one['doctor_profile_id']][] = [
                'offering_id' => (string) $one['id'],
                'name' => $one['name_ar'] ?? $one['name_en'] ?? null,
                'branch_id' => $one['branch_id'] === null ? null : (string) $one['branch_id'],
                'branch_name' => $one['branch_name'] === null ? null : (string) $one['branch_name'],
                'price_minor' => $one['price_minor'] === null ? null : (int) $one['price_minor'],
                'currency' => (string) $one['currency'],
                'duration_minutes' => (int) $one['duration_minutes'],
            ];
        }

        return $out;
    }

    private function assertActiveProvider(string $providerId): void
    {
        $exists = DB::table('providers')
            ->where('id', $providerId)
            ->where('status', 'active')
            ->exists();

        abort_unless($exists, 404);
    }
}
