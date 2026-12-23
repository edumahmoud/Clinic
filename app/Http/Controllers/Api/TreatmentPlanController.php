<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Authorization\ClinicalAccess;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Payments\ObligationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The patient's own treatment plan: the items the doctor planned, the visits booked
 * against them, and what each item costs, has been paid and still owes.
 *
 * Ownership is resolved through `patients.user_id`, so a plan is only ever read by the
 * patient it belongs to; another patient's plan is simply not in the answer, and a
 * single plan asked for by id is a 404 for anyone else. The plan is clinical content, so
 * each one is also put to ClinicalAccess with the patient as the actor: the patient's own
 * app is a legitimate reader, and it asks the same question the clinic's screens ask.
 * The money is the ledger's, read through ObligationService, never a second arithmetic.
 */
final class TreatmentPlanController extends Controller
{
    public function __construct(private readonly ObligationService $obligations) {}

    public function index(Request $request): JsonResponse
    {
        /** @var User|null $user */
        $user = $request->user();

        abort_if($user === null, 401);

        $patientIds = DB::table('patients')->where('user_id', (string) $user->id)->pluck('id')->all();

        if ($patientIds === []) {
            return response()->json(['data' => []]);
        }

        $plans = DB::table('treatment_plans as p')
            ->leftJoin('doctor_profiles as d', 'd.id', '=', 'p.doctor_profile_id')
            ->leftJoin('users as du', 'du.id', '=', 'd.user_id')
            ->leftJoin('branches as b', 'b.id', '=', 'p.branch_id')
            ->whereIn('p.patient_id', $patientIds)
            ->orderByDesc('p.opened_at')
            ->get([
                'p.id',
                'p.provider_id',
                'p.status',
                'p.opened_at',
                'p.notes',
                'du.name as doctor_name',
                'b.name as branch_name',
            ]);

        if ($plans->isEmpty()) {
            return response()->json(['data' => []]);
        }

        // The patient's own app reads through the clinical policy too, so a plan the
        // policy would refuse is not in this answer.
        $access = app(ClinicalAccess::class);
        $plans = $plans->filter(
            static fn (object $plan): bool => $access->mayReadPlan(
                (string) $plan->provider_id,
                (string) $plan->id,
                (string) $user->id,
            )
        )->values();

        if ($plans->isEmpty()) {
            return response()->json(['data' => []]);
        }

        $planIds = [];
        $providerOf = [];

        foreach ($plans as $plan) {
            /** @var array<string, mixed> $row */
            $row = (array) $plan;
            $planIds[] = (string) $row['id'];
            $providerOf[(string) $row['id']] = (string) $row['provider_id'];
        }

        $items = DB::table('treatment_plan_items as i')
            ->leftJoin('provider_services as s', 's.id', '=', 'i.provider_service_id')
            ->whereIn('i.plan_id', $planIds)
            ->orderBy('i.sort_order')
            ->get([
                'i.id',
                'i.plan_id',
                'i.provider_id',
                'i.tooth_area',
                'i.price_minor',
                'i.currency',
                'i.sessions',
                'i.status',
                's.name_ar as service_ar',
                's.name_en as service_en',
            ]);

        $itemIds = [];
        $itemProvider = [];

        foreach ($items as $item) {
            /** @var array<string, mixed> $row */
            $row = (array) $item;
            $itemIds[] = (string) $row['id'];
            $itemProvider[(string) $row['id']] = (string) $row['provider_id'];
        }

        $visits = $itemIds === []
            ? collect()
            : DB::table('appointments')
                ->whereIn('plan_item_id', $itemIds)
                ->orderBy('starts_at')
                ->get(['id', 'plan_item_id', 'starts_at', 'status']);

        $obligations = $itemIds === []
            ? collect()
            : DB::table('payment_obligations')
                ->whereIn('plan_item_id', $itemIds)
                ->get(['id', 'plan_item_id', 'amount_minor', 'currency', 'state']);

        $visitsByItem = [];
        foreach ($visits as $visit) {
            /** @var array<string, mixed> $row */
            $row = (array) $visit;
            $visitsByItem[(string) $row['plan_item_id']][] = [
                'id' => (string) $row['id'],
                'starts_at' => (string) $row['starts_at'],
                'status' => (string) $row['status'],
            ];
        }

        $obligationByItem = [];
        foreach ($obligations as $obligation) {
            /** @var array<string, mixed> $row */
            $row = (array) $obligation;
            $id = (string) $row['id'];

            $obligationByItem[(string) $row['plan_item_id']] = [
                'id' => $id,
                'amount_minor' => (int) $row['amount_minor'],
                'paid_minor' => $this->obligations->netPaidFor($id),
                'remaining_minor' => $this->obligations->outstanding($itemProvider[(string) $row['plan_item_id']], $id),
                'currency' => (string) $row['currency'],
                'state' => (string) $row['state'],
            ];
        }

        $itemsByPlan = [];
        foreach ($items as $item) {
            /** @var array<string, mixed> $row */
            $row = (array) $item;
            $itemId = (string) $row['id'];

            $itemsByPlan[(string) $row['plan_id']][] = [
                'id' => $itemId,
                'service_name' => (string) ($row['service_ar'] ?? $row['service_en'] ?? ''),
                'service_name_en' => (string) ($row['service_en'] ?? ''),
                'tooth_area' => $row['tooth_area'] === null ? null : (string) $row['tooth_area'],
                'price_minor' => $row['price_minor'] === null ? null : (int) $row['price_minor'],
                'currency' => (string) $row['currency'],
                'sessions' => (int) $row['sessions'],
                'status' => (string) $row['status'],
                'appointments' => $visitsByItem[$itemId] ?? [],
                'obligation' => $obligationByItem[$itemId] ?? null,
            ];
        }

        $data = [];

        foreach ($plans as $plan) {
            /** @var array<string, mixed> $row */
            $row = (array) $plan;
            $planId = (string) $row['id'];

            $data[] = [
                'id' => $planId,
                'status' => (string) $row['status'],
                'opened_at' => (string) $row['opened_at'],
                'notes' => $row['notes'] === null ? null : (string) $row['notes'],
                'doctor_name' => $row['doctor_name'] === null ? null : (string) $row['doctor_name'],
                'branch_name' => $row['branch_name'] === null ? null : (string) $row['branch_name'],
                'items' => $itemsByPlan[$planId] ?? [],
            ];
        }

        return response()->json(['data' => $data]);
    }
}
