<?php

declare(strict_types=1);

namespace App\Reports;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * One provider's numbers, read with grouped queries and bucketed into the days the
 * clinic actually lives in.
 *
 * The database stores UTC, and MySQL's timezone tables are not something a
 * deployment can be assumed to have loaded. So the aggregate runs per **UTC hour**
 * in SQL, and each hour is turned into a branch-local date in PHP through the
 * branch's own IANA timezone. That keeps daylight saving correct (Egypt observes it
 * again) and costs one query per report.
 *
 * Money comes from the payment ledger — the rows that record what was actually
 * collected and refunded — never from a computed field.
 */
final class ProviderReports
{
    private const FALLBACK_TIMEZONE = 'Africa/Cairo';

    /**
     * @param  array{from: string, to: string, branch_id?: string|null, doctor_profile_id?: string|null}  $filters
     * @return array<string, mixed>
     */
    public function appointments(string $providerId, array $filters): array
    {
        $timezones = $this->branchTimezones($providerId);

        $rows = $this->appointmentRows($providerId, $filters)
            ->selectRaw("date_format(starts_at, '%Y-%m-%d %H') as utc_hour")
            ->selectRaw('branch_id')
            ->selectRaw('doctor_profile_id')
            ->selectRaw('status')
            ->selectRaw('count(*) as appointments')
            ->groupByRaw("date_format(starts_at, '%Y-%m-%d %H'), branch_id, doctor_profile_id, status")
            ->get();

        $cells = [];
        $byStatus = [];
        $byDay = [];
        $byDoctor = [];
        $total = 0;

        foreach ($rows as $row) {
            /** @var array<string, mixed> $cell */
            $cell = (array) $row;
            $day = $this->localDay((string) $cell['utc_hour'], $timezones[(string) $cell['branch_id']] ?? self::FALLBACK_TIMEZONE);

            if ($this->outsideRange($day, $filters)) {
                continue;
            }

            $count = (int) $cell['appointments'];
            $doctor = (string) $cell['doctor_profile_id'];
            $status = (string) $cell['status'];
            $key = $day.'|'.$doctor.'|'.$status;

            $cells[$key] ??= ['day' => $day, 'doctor_profile_id' => $doctor, 'status' => $status, 'appointments' => 0];
            $cells[$key]['appointments'] += $count;

            $total += $count;
            $byStatus[$status] = ($byStatus[$status] ?? 0) + $count;
            $byDay[$day] = ($byDay[$day] ?? 0) + $count;
            $byDoctor[$doctor] = ($byDoctor[$doctor] ?? 0) + $count;
        }

        ksort($cells);
        ksort($byStatus);
        ksort($byDay);
        ksort($byDoctor);

        // How many visits were paid for and how many are still owed, counted from the
        // obligation each visit carries: a report never treats an unpaid visit as money,
        // and a visit with no obligation at all is `unbilled` rather than owing.
        $byPaymentState = [];
        $paymentRows = $this->appointmentRows($providerId, $filters)
            ->leftJoin('payment_obligations as po', function ($join): void {
                $join->on('po.appointment_id', '=', 'appointments.id')
                    ->on('po.provider_id', '=', 'appointments.provider_id');
            })
            ->selectRaw("coalesce(po.state, 'unbilled') as payment_state")
            ->selectRaw('count(distinct appointments.id) as appointments')
            ->groupByRaw("coalesce(po.state, 'unbilled')")
            ->get();

        foreach ($paymentRows as $paymentRow) {
            /** @var array<string, mixed> $paymentCell */
            $paymentCell = (array) $paymentRow;
            $byPaymentState[(string) $paymentCell['payment_state']] = (int) $paymentCell['appointments'];
        }

        ksort($byPaymentState);

        return [
            'range' => $this->range($filters, $timezones),
            'filters' => [
                'branch_id' => $filters['branch_id'] ?? null,
                'doctor_profile_id' => $filters['doctor_profile_id'] ?? null,
            ],
            'totals' => [
                'appointments' => $total,
                'by_status' => $byStatus,
                'by_payment_state' => $byPaymentState,
            ],
            'by_day' => $byDay,
            'by_doctor' => $byDoctor,
            'rows' => array_values($cells),
        ];
    }

    /**
     * What the ledger recorded: collected, refunded and the difference, per local
     * day, branch and currency. Currencies are never added together.
     *
     * @param  array{from: string, to: string, branch_id?: string|null}  $filters
     * @return array<string, mixed>
     */
    public function revenue(string $providerId, array $filters): array
    {
        $timezones = $this->branchTimezones($providerId);
        [$fromUtc, $toUtc] = $this->utcBounds($filters);

        $rows = DB::table('payment_transactions as t')
            ->join('payment_obligations as o', function ($join): void {
                $join->on('o.id', '=', 't.obligation_id')->on('o.provider_id', '=', 't.provider_id');
            })
            // Money may sit on a visit or on a plan item: the item's branch is the
            // plan's, so a collection is counted at the branch that made it either way.
            ->leftJoin('appointments as a', function ($join): void {
                $join->on('a.id', '=', 'o.appointment_id')->on('a.provider_id', '=', 'o.provider_id');
            })
            ->leftJoin('treatment_plan_items as pi', function ($join): void {
                $join->on('pi.id', '=', 'o.plan_item_id')->on('pi.provider_id', '=', 'o.provider_id');
            })
            ->leftJoin('treatment_plans as tp', function ($join): void {
                $join->on('tp.id', '=', 'pi.plan_id')->on('tp.provider_id', '=', 'pi.provider_id');
            })
            ->where('t.provider_id', $providerId)
            ->where('t.occurred_at', '>=', $fromUtc)
            ->where('t.occurred_at', '<', $toUtc)
            ->when(
                isset($filters['branch_id']),
                static fn (Builder $query): Builder => $query->whereRaw('coalesce(a.branch_id, tp.branch_id) = ?', [$filters['branch_id']])
            )
            ->selectRaw("date_format(t.occurred_at, '%Y-%m-%d %H') as utc_hour")
            ->selectRaw('coalesce(a.branch_id, tp.branch_id) as branch_id')
            ->selectRaw('t.currency')
            ->selectRaw('t.type')
            ->selectRaw('sum(t.amount_minor) as amount')
            ->selectRaw('count(*) as entries')
            ->groupByRaw("date_format(t.occurred_at, '%Y-%m-%d %H'), coalesce(a.branch_id, tp.branch_id), t.currency, t.type")
            ->get();

        $periods = [];
        $totals = [];

        foreach ($rows as $row) {
            /** @var array<string, mixed> $cell */
            $cell = (array) $row;
            $day = $this->localDay((string) $cell['utc_hour'], $timezones[(string) $cell['branch_id']] ?? self::FALLBACK_TIMEZONE);

            if ($this->outsideRange($day, $filters)) {
                continue;
            }

            $amount = (int) $cell['amount'];
            $currency = (string) $cell['currency'];
            $isRefund = (string) $cell['type'] === 'refund';
            $key = $day.'|'.$cell['branch_id'].'|'.$currency;

            $periods[$key] ??= [
                'day' => $day,
                'branch_id' => $cell['branch_id'],
                'currency' => $currency,
                'collected_minor' => 0,
                'refunded_minor' => 0,
                'net_minor' => 0,
                'entries' => 0,
            ];

            $periods[$key][$isRefund ? 'refunded_minor' : 'collected_minor'] += $amount;
            $periods[$key]['entries'] += (int) $cell['entries'];

            $totals[$currency] ??= [
                'currency' => $currency,
                'collected_minor' => 0,
                'refunded_minor' => 0,
                'net_minor' => 0,
                'entries' => 0,
            ];

            $totals[$currency][$isRefund ? 'refunded_minor' : 'collected_minor'] += $amount;
            $totals[$currency]['entries'] += (int) $cell['entries'];
        }

        foreach ($periods as $key => $period) {
            $periods[$key]['net_minor'] = $period['collected_minor'] - $period['refunded_minor'];
        }

        foreach ($totals as $currency => $total) {
            $totals[$currency]['net_minor'] = $total['collected_minor'] - $total['refunded_minor'];
        }

        ksort($periods);
        ksort($totals);

        return [
            'range' => $this->range($filters, $timezones),
            'filters' => ['branch_id' => $filters['branch_id'] ?? null],
            'totals' => array_values($totals),
            'rows' => array_values($periods),
            'basis' => 'payment ledger entries in the range; the obligation state is derived from them and is not reported as revenue',
        ];
    }

    /**
     * Attendance: how often people did not show up, and how often a booking was
     * cancelled before it happened.
     *
     * Definitions, recorded as decisions: the no-show rate is no-shows over
     * (completed + no-shows) — the visits that were supposed to happen; the
     * cancellation rate is cancellations over every appointment booked in the range.
     *
     * @param  array{from: string, to: string, branch_id?: string|null, doctor_profile_id?: string|null}  $filters
     * @return array<string, mixed>
     */
    public function rates(string $providerId, array $filters): array
    {
        $timezones = $this->branchTimezones($providerId);

        $rows = $this->appointmentRows($providerId, $filters)
            ->selectRaw("date_format(starts_at, '%Y-%m-%d %H') as utc_hour")
            ->selectRaw('branch_id')
            ->selectRaw('status')
            ->selectRaw('count(*) as appointments')
            ->groupByRaw("date_format(starts_at, '%Y-%m-%d %H'), branch_id, status")
            ->get();

        $counts = ['total' => 0, 'completed' => 0, 'no_show' => 0, 'cancelled' => 0, 'other' => 0];

        foreach ($rows as $row) {
            /** @var array<string, mixed> $cell */
            $cell = (array) $row;
            $day = $this->localDay((string) $cell['utc_hour'], $timezones[(string) $cell['branch_id']] ?? self::FALLBACK_TIMEZONE);

            if ($this->outsideRange($day, $filters)) {
                continue;
            }

            $status = (string) $cell['status'];
            $count = (int) $cell['appointments'];

            $counts['total'] += $count;

            if ($status === 'completed') {
                $counts['completed'] += $count;
            } elseif ($status === 'no_show') {
                $counts['no_show'] += $count;
            } elseif (str_starts_with($status, 'cancelled_by_')) {
                $counts['cancelled'] += $count;
            } else {
                $counts['other'] += $count;
            }
        }

        $attendance = $counts['completed'] + $counts['no_show'];

        return [
            'range' => $this->range($filters, $timezones),
            'filters' => [
                'branch_id' => $filters['branch_id'] ?? null,
                'doctor_profile_id' => $filters['doctor_profile_id'] ?? null,
            ],
            'counts' => $counts,
            'no_show_rate' => $attendance === 0 ? null : round($counts['no_show'] / $attendance, 4),
            'cancellation_rate' => $counts['total'] === 0 ? null : round($counts['cancelled'] / $counts['total'], 4),
            'definitions' => [
                'no_show_rate' => 'no_show / (completed + no_show)',
                'cancellation_rate' => 'cancelled_by_* / all appointments in the range',
            ],
        ];
    }

    /**
     * The branch timezones of this provider, in one query.
     *
     * @return array<string, string>
     */
    private function branchTimezones(string $providerId): array
    {
        $map = [];

        foreach (DB::table('branches')->where('provider_id', $providerId)->get(['id', 'timezone']) as $branch) {
            /** @var array<string, mixed> $row */
            $row = (array) $branch;
            $timezone = $row['timezone'];

            $map[(string) $row['id']] = is_string($timezone) && $timezone !== '' ? $timezone : self::FALLBACK_TIMEZONE;
        }

        return $map;
    }

    /**
     * A UTC hour bucket, as the branch-local calendar day it belongs to.
     */
    private function localDay(string $utcHour, string $timezone): string
    {
        return CarbonImmutable::parse($utcHour.':00:00', 'UTC')
            ->setTimezone($timezone)
            ->toDateString();
    }

    /**
     * @param  array{from: string, to: string}  $filters
     */
    private function outsideRange(string $day, array $filters): bool
    {
        return $day < $filters['from'] || $day > $filters['to'];
    }

    /**
     * The SQL window, widened by a day on each side so that no branch's local day
     * falls outside it; the exact local range is applied after the conversion.
     *
     * @param  array{from: string, to: string}  $filters
     * @return array{0: string, 1: string}
     */
    private function utcBounds(array $filters): array
    {
        return [
            CarbonImmutable::parse($filters['from'], 'UTC')->subDay()->startOfDay()->toDateTimeString(),
            CarbonImmutable::parse($filters['to'], 'UTC')->addDays(2)->startOfDay()->toDateTimeString(),
        ];
    }

    /**
     * @param  array{from: string, to: string, branch_id?: string|null}  $filters
     * @param  array<string, string>  $timezones
     * @return array<string, mixed>
     */
    private function range(array $filters, array $timezones): array
    {
        $branchId = $filters['branch_id'] ?? null;
        $timezone = $branchId !== null
            ? ($timezones[$branchId] ?? self::FALLBACK_TIMEZONE)
            : 'per branch';

        return [
            'from' => $filters['from'],
            'to' => $filters['to'],
            'day_basis' => 'branch local day',
            'timezone' => $timezone,
        ];
    }

    /**
     * @param  array{from: string, to: string, branch_id?: string|null, doctor_profile_id?: string|null}  $filters
     */
    private function appointmentRows(string $providerId, array $filters): Builder
    {
        [$fromUtc, $toUtc] = $this->utcBounds($filters);

        // Every column is qualified: the report queries join the ledger onto this table,
        // and a bare `provider_id` is ambiguous the moment a second table has one.
        return DB::table('appointments')
            ->where('appointments.provider_id', $providerId)
            ->where('appointments.starts_at', '>=', $fromUtc)
            ->where('appointments.starts_at', '<', $toUtc)
            ->when(
                isset($filters['branch_id']),
                static fn (Builder $query): Builder => $query->where('appointments.branch_id', $filters['branch_id'])
            )
            ->when(
                isset($filters['doctor_profile_id']),
                static fn (Builder $query): Builder => $query->where('appointments.doctor_profile_id', $filters['doctor_profile_id'])
            );
    }
}
