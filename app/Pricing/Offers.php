<?php

declare(strict_types=1);

namespace App\Pricing;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Which offer a price gets, if any.
 *
 * One offer applies and never two: offers are a discount, not a stack. When several are
 * live for the same visit, the one that takes the most off the price wins.
 */
final class Offers
{
    /**
     * The offer for one price, in the shape a screen reads.
     *
     * The reads send this next to the published price, so a screen never has to
     * work out an offer for itself and cannot show a number the till disagrees with.
     *
     * @return array{label: string, discount_minor: int, final_minor: int}|null
     */
    public function shape(
        string $providerId,
        ?int $priceMinor,
        ?string $serviceId = null,
        ?string $doctorId = null,
        ?string $branchId = null,
    ): ?array {
        if ($priceMinor === null) {
            return null;
        }

        $best = $this->best($providerId, $priceMinor, $serviceId, $doctorId, $branchId);

        if ($best === null) {
            return null;
        }

        return [
            'label' => (string) $best['label'],
            'discount_minor' => (int) $best['discount_minor'],
            'final_minor' => (int) $best['final_minor'],
        ];
    }

    /**
     * The best offer for one price, and what it takes off.
     *
     * @return array{id: string, label: string, discount_minor: int, final_minor: int}|null
     */
    public function best(
        string $providerId,
        int $priceMinor,
        ?string $serviceId = null,
        ?string $doctorId = null,
        ?string $branchId = null,
        ?CarbonImmutable $at = null,
    ): ?array {
        if ($priceMinor <= 0) {
            return null;
        }

        $now = ($at ?? CarbonImmutable::now('UTC'))->utc()->toDateTimeString();

        $rows = DB::table('price_offers')
            ->where('provider_id', $providerId)
            ->where('status', 'active')
            ->where('starts_at', '<=', $now)
            ->where('ends_at', '>', $now)
            ->where(function ($query): void {
                $query->whereNull('max_uses')->orWhereColumn('used_count', '<', 'max_uses');
            })
            ->where(function ($query) use ($serviceId, $doctorId, $branchId): void {
                $query->where('scope', 'all');

                if ($serviceId !== null) {
                    $query->orWhere(function ($inner) use ($serviceId): void {
                        $inner->where('scope', 'service')->where('provider_service_id', $serviceId);
                    });
                }

                if ($doctorId !== null) {
                    $query->orWhere(function ($inner) use ($doctorId): void {
                        $inner->where('scope', 'doctor')->where('doctor_profile_id', $doctorId);
                    });
                }

                if ($branchId !== null) {
                    $query->orWhere(function ($inner) use ($branchId): void {
                        $inner->where('scope', 'branch')->where('branch_id', $branchId);
                    });
                }
            })
            ->get(['id', 'name', 'kind', 'percent_off', 'amount_off_minor'])
            ->all();

        $best = null;

        foreach ($rows as $row) {
            /** @var array<string, mixed> $offer */
            $offer = (array) $row;
            $discount = $this->discountFor($offer, $priceMinor);

            if ($discount <= 0) {
                continue;
            }

            if ($best === null || $discount > $best['discount_minor']) {
                $best = [
                    'id' => (string) $offer['id'],
                    'label' => (string) $offer['name'],
                    'discount_minor' => $discount,
                    'final_minor' => $priceMinor - $discount,
                ];
            }
        }

        return $best;
    }

    /**
     * @param  array<string, mixed>  $offer
     */
    public function discountFor(array $offer, int $priceMinor): int
    {
        $kind = (string) ($offer['kind'] ?? '');

        $discount = match ($kind) {
            'percent' => intdiv($priceMinor * max(0, min(100, (int) ($offer['percent_off'] ?? 0))), 100),
            'amount' => max(0, (int) ($offer['amount_off_minor'] ?? 0)),
            default => 0,
        };

        // A discount never makes a visit free by accident: it stops one unit short of
        // the price, so the ledger always has a positive amount to record.
        return max(0, min($discount, $priceMinor - 1));
    }

    public function markUsed(string $offerId): void
    {
        DB::table('price_offers')->where('id', $offerId)->increment('used_count', 1, ['updated_at' => now()]);
    }
}
