<?php

declare(strict_types=1);

namespace App\Reports;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * One provider's numbers, read with grouped queries.
 *
 * Every report is one aggregate query over the provider's own rows: no per-row
 * lookups, and the provider id is in every WHERE clause, so a report can never
 * reach another tenant. Money comes from the payment ledger — the rows that record
 * what was actually collected and refunded — never from a computed field.
 *
 * Days are UTC days, and each response says so. Grouping by the branch's local day
 * needs either MySQL's timezone tables or a per-branch offset, and that is an open
 * decision (Q-12) rather than something to guess.
 */
final class ProviderReports
{
    /**
     * @param  array{from: string, to: string, branch_id?: string|null, doctor_profile_id?: string|null}  $filters
     * @return array<string, mixed>
     */
    public function appointments(string $providerId, array $filters): array
    {
        $rows = $this->appointmentRows($providerId, $filters)
            ->selectRaw('date(starts_at) as day')
            ->selectRaw('doctor_profile_id')
            ->selectRaw('status')
            ->selectRaw('count(*) as appointments')
            ->groupByRaw('date(starts_at), doctor_profile_id, status')
            ->orderByRaw('date(starts_at)')
            ->get();

        $byStatus = [];
        $byDay = [];
        $byDoctor = [];
        $total = 0;

        foreach ($rows as $row) {
            /** @var array<string, mixed> $cell */
            $cell = (array) $row;
            $count = (int) $cell['appointments'];
            $day = (string) $cell['day'];
            $doctor = (string) $cell['doctor_profile_id'];
            $status = (string) $cell['status'];

            $total += $count;
            $byStatus[$status] = ($byStatus[$status] ?? 0) + $count;
            $byDay[$day] = ($byDay[$day] ?? 0) + $count;
            $byDoctor[$doctor] = ($byDoctor[$doctor] ?? 0) + $count;
        }

        ksort($byStatus);
        ksort($byDay);
        ksort($byDoctor);

        return [
            'range' => ['from' => $filters['from'], 'to' => $filters['to'], 'day_basis' => 'UTC'],
            'filters' => [
                'branch_id' => $filters['branch_id'] ?? null,
                'doctor_profile_id' => $filters['doctor_profile_id'] ?? null,
            ],
            'totals' => ['appointments' => $total, 'by_status' => $byStatus],
            'by_day' => $byDay,
            'by_doctor' => $byDoctor,
            'rows' => array_map(static function (object $row): array {
                /** @var array<string, mixed> $cell */
                $cell = (array) $row;

                return [
                    'day' => (string) $cell['day'],
                    'doctor_profile_id' => (string) $cell['doctor_profile_id'],
                    'status' => (string) $cell['status'],
                    'appointments' => (int) $cell['appointments'],
                ];
            }, $rows->all()),
        ];
    }

    /**
     * What the ledger recorded: collected, refunded and the difference, per period,
     * branch and currency. Currencies are never added together.
     *
     * @param  array{from: string, to: string, branch_id?: string|null}  $filters
     * @return array<string, mixed>
     */
    public function revenue(string $providerId, array $filters): array
    {
        $rows = DB::table('payment_transactions as t')
            ->join('payment_obligations as o', function ($join): void {
                $join->on('o.id', '=', 't.obligation_id')->on('o.provider_id', '=', 't.provider_id');
            })
            ->join('appointments as a', function ($join): void {
                $join->on('a.id', '=', 'o.appointment_id')->on('a.provider_id', '=', 'o.provider_id');
            })
            ->where('t.provider_id', $providerId)
            ->whereBetween('t.occurred_at', [$filters['from'].' 00:00:00', $filters['to'].' 23:59:59'])
            ->when(
                isset($filters['branch_id']),
                static fn (Builder $query): Builder => $query->where('a.branch_id', $filters['branch_id'])
            )
            ->selectRaw('date(t.occurred_at) as day')
            ->selectRaw('a.branch_id')
            ->selectRaw('t.currency')
            ->selectRaw('t.type')
            ->selectRaw('sum(t.amount_minor) as amount')
            ->selectRaw('count(*) as entries')
            ->groupByRaw('date(t.occurred_at), a.branch_id, t.currency, t.type')
            ->orderByRaw('date(t.occurred_at)')
            ->get();

        $periods = [];
        $totals = [];

        foreach ($rows as $row) {
            /** @var array<string, mixed> $cell */
            $cell = (array) $row;
            $key = $cell['day'].'|'.$cell['branch_id'].'|'.$cell['currency'];
            $amount = (int) $cell['amount'];
            $currency = (string) $cell['currency'];
            $isRefund = (string) $cell['type'] === 'refund';

            $periods[$key] ??= [
                'day' => (string) $cell['day'],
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

        ksort($totals);

        return [
            'range' => ['from' => $filters['from'], 'to' => $filters['to'], 'day_basis' => 'UTC'],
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
        $rows = $this->appointmentRows($providerId, $filters)
            ->selectRaw('status')
            ->selectRaw('count(*) as appointments')
            ->groupBy('status')
            ->get();

        $counts = ['total' => 0, 'completed' => 0, 'no_show' => 0, 'cancelled' => 0, 'other' => 0];

        foreach ($rows as $row) {
            /** @var array<string, mixed> $cell */
            $cell = (array) $row;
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
            'range' => ['from' => $filters['from'], 'to' => $filters['to'], 'day_basis' => 'UTC'],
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
     * @param  array{from: string, to: string, branch_id?: string|null, doctor_profile_id?: string|null}  $filters
     */
    private function appointmentRows(string $providerId, array $filters): Builder
    {
        return DB::table('appointments')
            ->where('provider_id', $providerId)
            ->whereBetween('starts_at', [$filters['from'].' 00:00:00', $filters['to'].' 23:59:59'])
            ->when(
                isset($filters['branch_id']),
                static fn (Builder $query): Builder => $query->where('branch_id', $filters['branch_id'])
            )
            ->when(
                isset($filters['doctor_profile_id']),
                static fn (Builder $query): Builder => $query->where('doctor_profile_id', $filters['doctor_profile_id'])
            );
    }
}
