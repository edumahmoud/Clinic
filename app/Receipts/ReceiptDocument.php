<?php

declare(strict_types=1);

namespace App\Receipts;

use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * What the clinic hands the patient for one visit.
 *
 * Read from the ledger - `payment_transactions` - and never from a computed column: the
 * receipt says what was actually collected, by whom and how, so a figure that was never
 * confirmed at the desk cannot appear on a piece of paper the patient keeps. A visit
 * still owing money reads with the amount due, which is the point of printing it.
 *
 * One assembly, two readers: the print-ready page and the API the app draws its own
 * receipt from. The numbers cannot drift between them because there is only one place
 * that counts them.
 */
final class ReceiptDocument
{
    /**
     * @return array<string, mixed>
     */
    public function forVisit(string $providerId, string $appointmentId): array
    {
        $record = DB::table('appointments as a')
            ->join('providers as p', 'p.id', '=', 'a.provider_id')
            ->join('branches as b', function ($join): void {
                $join->on('b.id', '=', 'a.branch_id')->on('b.provider_id', '=', 'a.provider_id');
            })
            ->leftJoin('patients as pa', 'pa.id', '=', 'a.patient_id')
            ->leftJoin('doctor_profiles as d', 'd.id', '=', 'a.doctor_profile_id')
            ->leftJoin('users as du', 'du.id', '=', 'd.user_id')
            ->leftJoin('doctor_service_branches as o', 'o.id', '=', 'a.offering_id')
            ->leftJoin('provider_services as s', 's.id', '=', 'o.provider_service_id')
            // A follow-up session is the plan item's, so the receipt names the item.
            ->leftJoin('treatment_plan_items as pi', 'pi.id', '=', 'a.plan_item_id')
            ->leftJoin('provider_services as psi', 'psi.id', '=', 'pi.provider_service_id')
            ->where('a.provider_id', $providerId)
            ->where('a.id', $appointmentId)
            ->first([
                'a.*',
                'p.display_name as provider_name',
                'b.name as branch_name',
                'b.city as branch_city',
                'pa.display_name as patient_name',
                'du.name as doctor_name',
                DB::raw('coalesce(psi.name_ar, s.name_ar) as service_name_ar'),
                DB::raw('coalesce(psi.name_en, s.name_en) as service_name_en'),
                DB::raw('psi.name_ar as item_service_ar'),
            ]);

        if ($record === null) {
            throw new NotFoundHttpException(__('errors.not_found.appointment'));
        }

        /** @var array<string, mixed> $row */
        $row = (array) $record;

        $obligation = DB::table('payment_obligations')
            ->where('provider_id', $providerId)
            ->where('appointment_id', $appointmentId)
            ->orderByDesc('created_at')
            ->first();

        // A follow-up session is the plan item's, and so is its money.
        if ($obligation === null) {
            $planItemId = $row['plan_item_id'] ?? null;

            if (is_string($planItemId)) {
                $obligation = DB::table('payment_obligations')
                    ->where('provider_id', $providerId)
                    ->where('plan_item_id', $planItemId)
                    ->orderByDesc('created_at')
                    ->first();
            }
        }

        /** @var array<string, mixed> $obligationRow */
        $obligationRow = $obligation === null ? [] : (array) $obligation;

        $entries = [];

        if ($obligation !== null) {
            $entries = DB::table('payment_transactions as t')
                ->leftJoin('users as u', 'u.id', '=', 't.actor_user_id')
                ->where('t.obligation_id', (string) $obligationRow['id'])
                ->orderBy('t.occurred_at')
                ->get(['t.type', 't.amount_minor', 't.method', 't.occurred_at', 'u.name as actor_name'])
                ->map(static fn (object $entry): array => [
                    'type' => (string) ((array) $entry)['type'],
                    'amount_minor' => (int) ((array) $entry)['amount_minor'],
                    'method' => (string) ((array) $entry)['method'],
                    'occurred_at' => (string) ((array) $entry)['occurred_at'],
                    'actor_name' => ((array) $entry)['actor_name'] === null ? null : (string) ((array) $entry)['actor_name'],
                ])
                ->all();
        }

        $paid = 0;
        $refunded = 0;

        foreach ($entries as $entry) {
            if ($entry['type'] === 'refund') {
                $refunded += $entry['amount_minor'];
            } else {
                $paid += $entry['amount_minor'];
            }
        }

        $amount = (int) ($obligationRow['amount_minor'] ?? (int) $row['price_minor']);

        return [
            'provider_name' => (string) $row['provider_name'],
            'branch_name' => (string) $row['branch_name'],
            'branch_city' => $row['branch_city'] === null ? null : (string) $row['branch_city'],
            'patient_name' => $row['patient_name'] === null ? null : (string) $row['patient_name'],
            'doctor_name' => $row['doctor_name'] === null ? null : (string) $row['doctor_name'],
            // The item's name wins on a session visit: the paper says what the patient
            // is paying for, not what the visit was booked as.
            'service_name' => is_string($row['item_service_ar'] ?? null) && $row['item_service_ar'] !== ''
                ? (string) $row['item_service_ar']
                : (is_string($row['service_name_snapshot'] ?? null) && $row['service_name_snapshot'] !== ''
                    ? (string) $row['service_name_snapshot']
                    : ($row['service_name_ar'] === null
                        ? ($row['service_name_en'] === null ? null : (string) $row['service_name_en'])
                        : (string) $row['service_name_ar'])),
            'starts_at' => (string) $row['starts_at'],
            'booking_reference' => $row['booking_reference'] === null ? (string) $row['id'] : (string) $row['booking_reference'],
            'receipt_number' => 'R-'.strtoupper(substr((string) $row['id'], 0, 8)),
            'currency' => (string) ($obligationRow['currency'] ?? $row['currency']),
            'amount_minor' => $amount,
            // What the visit would have cost and what the offer took off it, so the
            // receipt shows the same numbers the patient was quoted.
            'original_amount_minor' => (int) ($row['original_price_minor'] ?? $amount),
            'discount_minor' => (int) ($row['discount_minor'] ?? 0),
            'offer_label' => is_string($row['offer_label'] ?? null) ? (string) $row['offer_label'] : null,
            'paid_minor' => $paid,
            'refunded_minor' => $refunded,
            'remaining_minor' => max(0, $amount - ($paid - $refunded)),
            'method' => (string) ($obligationRow['payment_method'] ?? 'cash'),
            'entries' => $entries,
        ];
    }
}
