<?php

declare(strict_types=1);

namespace App\Reports;

use Illuminate\Support\Facades\DB;

/**
 * What one doctor did in a period, counted from the ledger.
 *
 * Two rules decide every number here. A visit counts when it was actually completed -
 * a booked or cancelled one is not work that happened. Money counts only when the desk
 * confirmed it, so it comes from `payment_transactions`, never from what a visit was
 * priced at: an unpaid visit is work, not income.
 *
 * The service is the name written on the visit when it was booked, so renaming the
 * catalogue today does not rewrite last month.
 */
final class DoctorStats
{
    /**
     * @return array{
     *     totals: array{visits: int, collected_minor: int, refunded_minor: int, net_minor: int},
     *     by_service: array<int, array{service: string, visits: int, collected_minor: int, net_minor: int}>,
     *     currency: string
     * }
     */
    public function forDoctor(
        string $providerId,
        string $doctorProfileId,
        string $fromUtc,
        string $toUtc,
        ?string $branchId = null,
    ): array {
        $visits = DB::table('appointments as a')
            ->leftJoin('doctor_service_branches as o', function ($join): void {
                $join->on('o.id', '=', 'a.offering_id')->on('o.provider_id', '=', 'a.provider_id');
            })
            ->leftJoin('provider_services as s', function ($join): void {
                $join->on('s.id', '=', 'o.provider_service_id')->on('s.provider_id', '=', 'o.provider_id');
            })
            ->where('a.provider_id', $providerId)
            ->where('a.doctor_profile_id', $doctorProfileId)
            ->where('a.status', 'completed')
            ->where('a.starts_at', '>=', $fromUtc)
            ->where('a.starts_at', '<', $toUtc)
            ->when(
                $branchId !== null,
                static fn ($query) => $query->where('a.branch_id', $branchId),
            )
            ->selectRaw("coalesce(a.service_name_snapshot, s.name_ar, s.name_en, '—') as service")
            ->selectRaw('count(*) as visits')
            ->selectRaw('sum(a.price_minor) as priced_minor')
            ->selectRaw('min(a.currency) as currency')
            ->groupByRaw("coalesce(a.service_name_snapshot, s.name_ar, s.name_en, '—')")
            ->get();

        $money = DB::table('payment_transactions as t')
            ->join('payment_obligations as po', 'po.id', '=', 't.obligation_id')
            ->join('appointments as a', function ($join): void {
                $join->on('a.id', '=', 'po.appointment_id')->on('a.provider_id', '=', 'po.provider_id');
            })
            ->leftJoin('doctor_service_branches as o', function ($join): void {
                $join->on('o.id', '=', 'a.offering_id')->on('o.provider_id', '=', 'a.provider_id');
            })
            ->leftJoin('provider_services as s', function ($join): void {
                $join->on('s.id', '=', 'o.provider_service_id')->on('s.provider_id', '=', 'o.provider_id');
            })
            ->where('a.provider_id', $providerId)
            ->where('a.doctor_profile_id', $doctorProfileId)
            ->where('a.status', 'completed')
            ->where('a.starts_at', '>=', $fromUtc)
            ->where('a.starts_at', '<', $toUtc)
            ->when(
                $branchId !== null,
                static fn ($query) => $query->where('a.branch_id', $branchId),
            )
            ->selectRaw("coalesce(a.service_name_snapshot, s.name_ar, s.name_en, '—') as service")
            ->selectRaw("sum(case when t.type = 'payment' then t.amount_minor else 0 end) as collected_minor")
            ->selectRaw("sum(case when t.type = 'refund' then t.amount_minor else 0 end) as refunded_minor")
            ->groupByRaw("coalesce(a.service_name_snapshot, s.name_ar, s.name_en, '—')")
            ->get();

        // A follow-up session carries no obligation of its own: its money sits on the
        // plan item, so the item's collections are read separately and added once.
        $itemMoney = DB::table('payment_transactions as t')
            ->join('payment_obligations as po', function ($join): void {
                $join->on('po.id', '=', 't.obligation_id')->on('po.provider_id', '=', 't.provider_id');
            })
            ->join('treatment_plan_items as pi', function ($join): void {
                $join->on('pi.id', '=', 'po.plan_item_id')->on('pi.provider_id', '=', 'po.provider_id');
            })
            ->join('treatment_plans as tp', function ($join): void {
                $join->on('tp.id', '=', 'pi.plan_id')->on('tp.provider_id', '=', 'pi.provider_id');
            })
            ->join('provider_services as ps', function ($join): void {
                $join->on('ps.id', '=', 'pi.provider_service_id')->on('ps.provider_id', '=', 'pi.provider_id');
            })
            ->where('t.provider_id', $providerId)
            ->where('tp.doctor_profile_id', $doctorProfileId)
            ->where('t.occurred_at', '>=', $fromUtc)
            ->where('t.occurred_at', '<', $toUtc)
            ->when(
                $branchId !== null,
                static fn ($query) => $query->where('tp.branch_id', $branchId),
            )
            ->selectRaw("coalesce(ps.name_ar, ps.name_en, '—') as service")
            ->selectRaw("sum(case when t.type = 'payment' then t.amount_minor else 0 end) as collected_minor")
            ->selectRaw("sum(case when t.type = 'refund' then t.amount_minor else 0 end) as refunded_minor")
            ->groupByRaw("coalesce(ps.name_ar, ps.name_en, '—')")
            ->get();

        $byService = [];
        $currency = 'EGP';

        foreach ($visits as $row) {
            /** @var array<string, mixed> $visit */
            $visit = (array) $row;
            $service = (string) $visit['service'];
            $currency = (string) ($visit['currency'] ?? $currency);

            $byService[$service] = [
                'service' => $service,
                'visits' => (int) $visit['visits'],
                'collected_minor' => 0,
                'net_minor' => 0,
            ];
        }

        $collected = 0;
        $refunded = 0;

        foreach ($money as $row) {
            /** @var array<string, mixed> $entry */
            $entry = (array) $row;
            $service = (string) $entry['service'];
            $paid = (int) $entry['collected_minor'];
            $back = (int) $entry['refunded_minor'];

            $collected += $paid;
            $refunded += $back;

            // Money without a completed visit is not this report's: it belongs to a
            // visit that has not happened, and counting it would invent work.
            if (! isset($byService[$service])) {
                continue;
            }

            $byService[$service]['collected_minor'] = $paid;
            $byService[$service]['net_minor'] = $paid - $back;
        }

        foreach ($itemMoney as $row) {
            /** @var array<string, mixed> $entry */
            $entry = (array) $row;
            $service = (string) $entry['service'];
            $paid = (int) $entry['collected_minor'];
            $back = (int) $entry['refunded_minor'];

            $collected += $paid;
            $refunded += $back;

            // An item can be collected before its first session: the row is the money
            // that was taken, and it says so by carrying no visits.
            $byService[$service] ??= [
                'service' => $service,
                'visits' => 0,
                'collected_minor' => 0,
                'net_minor' => 0,
            ];

            $byService[$service]['collected_minor'] += $paid;
            $byService[$service]['net_minor'] += $paid - $back;
        }

        // The row order the screen asks for: most visits first, then the most money.
        usort($byService, static function (array $a, array $b): int {
            return $b['visits'] <=> $a['visits'] ?: $b['collected_minor'] <=> $a['collected_minor'];
        });

        $totalVisits = 0;

        foreach ($byService as $row) {
            $totalVisits += $row['visits'];
        }

        return [
            'totals' => [
                'visits' => $totalVisits,
                'collected_minor' => $collected,
                'refunded_minor' => $refunded,
                'net_minor' => $collected - $refunded,
            ],
            'by_service' => $byService,
            'currency' => $currency,
        ];
    }
}
