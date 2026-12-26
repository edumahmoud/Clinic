<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Booking\BranchTime;
use App\Http\Controllers\Controller;
use App\Http\Requests\AvailabilityRequest;
use App\Scheduling\Availability;
use App\Scheduling\DoctorWeekScope;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * Bookable slots for one offering inside a window of branch-local dates.
 *
 * Times come back in UTC with the branch timezone beside them, so a client never
 * has to guess which calendar a slot belongs to.
 */
final class AvailabilityController extends Controller
{
    public function index(AvailabilityRequest $request, Availability $availability, string $provider): JsonResponse
    {
        $offering = DB::table('doctor_service_branches')
            ->where('provider_id', $provider)
            ->where('id', $request->offeringId())
            ->first();

        abort_if($offering === null, 404);

        /** @var array<string, mixed> $row */
        $row = (array) $offering;
        $timezone = $this->timezone($provider, $row);

        $from = CarbonImmutable::createFromFormat('Y-m-d', $request->from(), $timezone)?->startOfDay()->utc();
        $to = CarbonImmutable::createFromFormat('Y-m-d', $request->to(), $timezone)?->endOfDay()->utc();

        abort_if($from === null || $to === null, 422);

        // The same answer the patient's side gives: every slot with its own state, the
        // bookable ones in `slots` and the rest - booked, or unavailable and why - in
        // `unavailable_slots`.
        $times = $availability->timesFor($provider, $request->offeringId(), $from, $to);

        return response()->json([
            'offering_id' => $request->offeringId(),
            'timezone' => $timezone,
            'from' => $request->from(),
            'to' => $request->to(),
            'slots' => $times->where('state', Availability::STATE_AVAILABLE)->values()->all(),
            'unavailable_slots' => $times->where('state', '!=', Availability::STATE_AVAILABLE)->values()->all(),
        ]);
    }

    /**
     * The branch timezone, falling back to the schedule's when the offering is
     * provider-wide and therefore has no branch.
     *
     * @param  array<string, mixed>  $offering
     */
    private function timezone(string $provider, array $offering): string
    {
        if ($offering['branch_id'] !== null) {
            return BranchTime::timezone($provider, (string) $offering['branch_id']);
        }

        $week = DoctorWeekScope::published(
            $provider,
            (string) ($offering['doctor_profile_id'] ?? ''),
            (string) $offering['id'],
            '',
        );

        $scheduleTimezone = $week === null ? null : (string) $week['timezone'];

        return $scheduleTimezone !== null && $scheduleTimezone !== '' ? $scheduleTimezone : 'Africa/Cairo';
    }
}
