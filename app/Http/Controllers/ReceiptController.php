<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Authorization\ProviderAccess;
use App\Models\User;
use App\Support\Branding;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The receipt for one visit, as the clinic hands it over.
 *
 * It is read from the ledger - `payment_transactions` - and never from a computed
 * column: the receipt says what was actually collected, by whom and how, so a figure
 * that was never confirmed at the desk cannot appear on a piece of paper the patient
 * keeps. A visit still owing money prints with the amount due, which is the point of
 * printing it at the counter.
 *
 * Served as a print-ready page: the browser's own "print to PDF" makes the file, so the
 * deployment needs no PDF engine. The numbers, not the format, are what the patient
 * takes away.
 */
final class ReceiptController extends Controller
{
    public function show(Request $request, string $provider, string $appointment): Response
    {
        $user = Auth::user();

        if (! $user instanceof User) {
            abort(403);
        }

        $access = new ProviderAccess((string) $user->id);
        $branchId = DB::table('appointments')
            ->where('provider_id', $provider)
            ->where('id', $appointment)
            ->value('branch_id');

        // A receipt is a money document: only the grant that may handle money opens it,
        // on the branch the visit belongs to.
        if (! is_string($branchId) || ! $access->mayActOnBranch($provider, 'finance', $branchId)) {
            abort(403);
        }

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
            ->where('a.provider_id', $provider)
            ->where('a.id', $appointment)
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
            ->where('provider_id', $provider)
            ->where('appointment_id', $appointment)
            ->orderByDesc('created_at')
            ->first();

        // A follow-up session is the plan item's, and so is its money: the receipt for
        // that visit is the item's receipt.
        if ($obligation === null) {
            $planItemId = $row['plan_item_id'] ?? null;

            if (is_string($planItemId)) {
                $obligation = DB::table('payment_obligations')
                    ->where('provider_id', $provider)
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

        return response()->view('receipt', [
            'providerId' => $provider,
            'logoUrl' => Branding::logoUrl($provider),
            'providerName' => (string) $row['provider_name'],
            'branchName' => (string) $row['branch_name'],
            'branchCity' => $row['branch_city'] === null ? null : (string) $row['branch_city'],
            'patientName' => $row['patient_name'] === null ? null : (string) $row['patient_name'],
            'doctorName' => $row['doctor_name'] === null ? null : (string) $row['doctor_name'],
            // The item's name wins on a session visit: the paper says what the patient
            // is paying for, not what the visit was booked as.
            'serviceName' => is_string($row['item_service_ar'] ?? null) && $row['item_service_ar'] !== ''
                ? (string) $row['item_service_ar']
                : (is_string($row['service_name_snapshot'] ?? null) && $row['service_name_snapshot'] !== ''
                    ? (string) $row['service_name_snapshot']
                    : ($row['service_name_ar'] === null
                        ? ($row['service_name_en'] === null ? null : (string) $row['service_name_en'])
                        : (string) $row['service_name_ar'])),
            'startsAt' => (string) $row['starts_at'],
            'bookingReference' => $row['booking_reference'] === null ? (string) $row['id'] : (string) $row['booking_reference'],
            'receiptNumber' => 'R-'.strtoupper(substr((string) $row['id'], 0, 8)),
            'currency' => (string) ($obligationRow['currency'] ?? $row['currency']),
            'amount' => $amount,
            // What the visit would have cost and what the offer took off it, so the
            // receipt shows the same numbers the patient was quoted.
            'originalAmount' => (int) ($row['original_price_minor'] ?? $amount),
            'discount' => (int) ($row['discount_minor'] ?? 0),
            'offerLabel' => is_string($row['offer_label'] ?? null) ? (string) $row['offer_label'] : null,
            'paid' => $paid,
            'refunded' => $refunded,
            'remaining' => max(0, $amount - ($paid - $refunded)),
            'method' => (string) ($obligationRow['payment_method'] ?? 'cash'),
            'entries' => $entries,
            'printedBy' => (string) $user->name,
            'printedAt' => now(),
        ]);
    }
}
