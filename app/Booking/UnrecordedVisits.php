<?php

declare(strict_types=1);

namespace App\Booking;

use App\Scheduling\OpeningHours;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The visit nobody recorded, closed by the centre's own clock.
 *
 * A visit that ends with nothing written against it - no attendance, no no-show, no
 * postponement - is the desk's unfinished business, not a visit that is still coming.
 * The centre decides how long it stays open: `providers.no_show_after_minutes`, and when
 * that is null, the end of the centre's working day on the day of the visit. After that
 * the platform records the only thing it can honestly record, which is that nobody said
 * the patient came.
 *
 * Two rules keep this from doing damage. It only touches the statuses the no-show
 * transition is defined from - `confirmed`, `checked_in` and `in_progress` - and never one
 * waiting on payment, which is somebody's business already. And it is driven by the stored
 * times, so a sweep that runs late, twice, or after a restart closes the same visit once -
 * the second run finds it at `no_show` and leaves it alone.
 *
 * A visit the desk checked in and the doctor never started is the case that used to fall
 * through: `confirmed` was the only status the sweep looked at, so an arrived patient sat
 * at `checked_in` for ever - still in the doctor's unfinished list, still "waiting" on the
 * patient's queue screen, counted in no figure at all. It is closed the same way, with its
 * own reason, because "came and was never taken in" is not "never came".
 */
final class UnrecordedVisits
{
    /** What the history says when the platform closed a visit nobody recorded. */
    public const REASON = 'unrecorded_visit_closed';

    /**
     * What the history says when the patient arrived and nobody took him in.
     *
     * Its own reason, so a report can tell the patient who never came from the one the
     * centre left sitting in the waiting room.
     */
    public const REASON_CHECKED_IN = 'unrecorded_checked_in';

    /** The statuses a visit nobody recorded can be closed from. */
    private const CLOSABLE = ['confirmed', 'checked_in', 'in_progress'];

    /** How far back a sweep looks: a centre closed for a holiday still gets its visits closed. */
    public const LOOKBACK_DAYS = 14;

    public function __construct(private readonly AppointmentLifecycle $lifecycle) {}

    /**
     * Close every visit whose window has run out, and answer with the ones closed.
     *
     * @return array<int, string>
     */
    public function closeDue(?CarbonImmutable $now = null): array
    {
        $now = ($now ?? CarbonImmutable::now('UTC'))->utc();
        $closed = [];

        // A deployment can reach production before the migration that adds the setting:
        // reading a column that is not there throws, and a sweep that throws closes
        // nothing. Absent means the centre has not chosen a window, which is the
        // narrower reading - the end of its working day.
        $hasSetting = Schema::hasColumn('providers', 'no_show_after_minutes');

        $providers = DB::table('providers')
            ->whereIn('status', ['active', 'pending'])
            ->get(['id'])
            ->all();

        foreach ($providers as $provider) {
            /** @var array<string, mixed> $row */
            $row = (array) $provider;
            $providerId = (string) $row['id'];

            $minutes = null;
            if ($hasSetting) {
                $stored = DB::table('providers')->where('id', $providerId)->value('no_show_after_minutes');
                $minutes = $stored === null ? null : (int) $stored;
            }

            $visits = DB::table('appointments')
                ->where('provider_id', $providerId)
                ->whereIn('status', self::CLOSABLE)
                ->where('ends_at', '<=', $now->toDateTimeString())
                ->where('ends_at', '>=', $now->subDays(self::LOOKBACK_DAYS)->toDateTimeString())
                ->orderBy('ends_at')
                ->get(['id', 'branch_id', 'ends_at', 'status'])
                ->all();

            foreach ($visits as $visit) {
                /** @var array<string, mixed> $visitRow */
                $visitRow = (array) $visit;

                if (! $this->due($providerId, $visitRow, $minutes, $now)) {
                    continue;
                }

                $result = $this->lifecycle->transition(
                    $providerId,
                    (string) $visitRow['id'],
                    'no-show',
                    null,
                    AppointmentHistory::SYSTEM,
                    (string) $visitRow['status'] === 'confirmed' ? self::REASON : self::REASON_CHECKED_IN,
                );

                // A visit somebody else moved while this sweep was reading it is not
                // this sweep's to close, and the conflict it answers with is the proof.
                if ($result->status === 'no_show') {
                    $closed[] = (string) $visitRow['id'];
                }
            }
        }

        return $closed;
    }

    /**
     * Whether this visit's window has run out.
     *
     * @param  array<string, mixed>  $visit
     */
    private function due(string $providerId, array $visit, ?int $minutes, CarbonImmutable $now): bool
    {
        $endsAt = CarbonImmutable::parse((string) $visit['ends_at'], 'UTC');

        if ($minutes !== null) {
            return $now->greaterThanOrEqualTo($endsAt->addMinutes($minutes));
        }

        return $now->greaterThanOrEqualTo($this->endOfWorkingDay($providerId, $visit, $endsAt));
    }

    /**
     * The end of the centre's working day on the day the visit was, in the branch's clock.
     *
     * A day the centre does not work has nothing to wait for, so the visit's own end is
     * the deadline: the answer is due as soon as the visit is over.
     *
     * @param  array<string, mixed>  $visit
     */
    private function endOfWorkingDay(string $providerId, array $visit, CarbonImmutable $endsAt): CarbonImmutable
    {
        $branchId = $visit['branch_id'] ?? null;

        if (! is_string($branchId) || $branchId === '') {
            return $endsAt;
        }

        $timezone = BranchTime::timezone($providerId, $branchId);
        $local = $endsAt->setTimezone($timezone);
        $week = OpeningHours::forBranch($providerId, $branchId);
        $windows = $week[strtolower($local->format('D'))] ?? null;

        if (! is_array($windows) || $windows === []) {
            return $endsAt;
        }

        $closing = '';
        foreach ($windows as $window) {
            $to = (string) $window['to'];

            if ($to !== '' && $to > $closing) {
                $closing = $to;
            }
        }

        if ($closing === '') {
            return $endsAt;
        }

        [$hour, $minute] = array_map('intval', explode(':', $closing));
        $closeLocal = $local->setTime($hour, $minute);

        // A window that runs past midnight closes on the next day, not before the visit.
        if ($closeLocal->lessThan($local)) {
            $closeLocal = $closeLocal->addDay();
        }

        return $closeLocal->setTimezone('UTC');
    }
}
