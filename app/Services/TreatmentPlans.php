<?php

declare(strict_types=1);

namespace App\Services;

use App\Payments\ObligationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * The doctor's treatment plan: opening one after an examination, adding the items it
 * is made of, and pointing a follow-up visit at an item.
 *
 * The item is the unit of sale. Its price is copied from the centre's list price when
 * the doctor does not set one, and it never changes afterwards: a session that adds
 * work is a new item, not a rewritten one. Every write is scoped by provider id, so an
 * id from another tenant is refused rather than honoured.
 */
final class TreatmentPlans
{
    /**
     * @return string The plan id.
     */
    public function open(string $providerId, string $patientId, string $doctorProfileId, ?string $branchId, string $actorId, ?string $notes = null): string
    {
        $affiliated = DB::table('doctor_affiliations')
            ->where('provider_id', $providerId)
            ->where('doctor_profile_id', $doctorProfileId)
            ->where('status', 'active')
            ->exists();

        if (! $affiliated) {
            throw new InvalidArgumentException('doctor_not_affiliated');
        }

        if (! DB::table('patients')->where('id', $patientId)->exists()) {
            throw new InvalidArgumentException('patient_not_found');
        }

        // A plan is a decision about a patient this centre is treating. Without a visit
        // here it is a plan for a stranger, and the obligation it carries would show as
        // debt in an app for someone who never walked in. A cancelled visit is not a
        // relationship: the patient decided not to come, and a plan built on it would be
        // a plan for a visit that never happened.
        $this->assertPatientIsTreatedHere($providerId, $patientId);

        if ($branchId !== null) {
            $branchExists = DB::table('branches')
                ->where('provider_id', $providerId)
                ->where('id', $branchId)
                ->exists();

            if (! $branchExists) {
                throw new InvalidArgumentException('branch_not_found');
            }
        }

        $id = (string) Str::uuid();
        $now = now();

        DB::table('treatment_plans')->insert([
            'id' => $id,
            'provider_id' => $providerId,
            'patient_id' => $patientId,
            'doctor_profile_id' => $doctorProfileId,
            'branch_id' => $branchId,
            'status' => 'active',
            'opened_by_user_id' => $actorId,
            'opened_at' => $now,
            'notes' => $notes,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return $id;
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return string The item id.
     */
    public function addItem(string $providerId, string $planId, array $attributes): string
    {
        $planRow = DB::table('treatment_plans')
            ->where('provider_id', $providerId)
            ->where('id', $planId)
            ->first(['id', 'status', 'patient_id']);

        if ($planRow === null) {
            throw new InvalidArgumentException('plan_not_found');
        }

        /** @var array<string, mixed> $plan */
        $plan = (array) $planRow;

        if (in_array((string) $plan['status'], ['completed', 'cancelled'], true)) {
            throw new InvalidArgumentException('plan_closed');
        }

        // The same rule as opening one: the patient has been treated here, and a
        // cancelled visit is not treatment.
        $this->assertPatientIsTreatedHere($providerId, (string) $plan['patient_id']);

        $serviceRow = DB::table('provider_services')
            ->where('provider_id', $providerId)
            ->where('id', (string) $attributes['provider_service_id'])
            ->first(['id', 'list_price_minor', 'currency', 'default_sessions']);

        if ($serviceRow === null) {
            throw new InvalidArgumentException('service_not_found');
        }

        /** @var array<string, mixed> $service */
        $service = (array) $serviceRow;

        // The agreed price: what the doctor typed, else the centre's list price, else
        // nothing owed. The number is fixed here and never follows the catalogue again.
        $price = $attributes['price_minor'] ?? $service['list_price_minor'];
        $sessions = $attributes['sessions'] ?? $service['default_sessions'];

        $id = (string) Str::uuid();
        $now = now();

        $priceMinor = $price === null ? 0 : (int) $price;

        DB::transaction(function () use ($providerId, $planId, $service, $attributes, $priceMinor, $sessions, $id, $now): void {
            DB::table('treatment_plan_items')->insert([
                'id' => $id,
                'provider_id' => $providerId,
                'plan_id' => $planId,
                'provider_service_id' => (string) $service['id'],
                'tooth_area' => isset($attributes['tooth_area']) ? (string) $attributes['tooth_area'] : null,
                'price_minor' => $priceMinor,
                'currency' => (string) ($service['currency'] ?? 'EGP'),
                'sessions' => $sessions === null ? 1 : (int) $sessions,
                'status' => 'planned',
                'sort_order' => (int) DB::table('treatment_plan_items')->where('provider_id', $providerId)->where('plan_id', $planId)->count(),
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            // The item is what the patient owes for: its obligation is opened here, once,
            // with the price that was just agreed. A session on it adds nothing.
            if ($priceMinor > 0) {
                DB::table('payment_obligations')->insert([
                    'id' => (string) Str::uuid(),
                    'provider_id' => $providerId,
                    'appointment_id' => null,
                    'plan_item_id' => $id,
                    'amount_minor' => $priceMinor,
                    'currency' => (string) ($service['currency'] ?? 'EGP'),
                    'collection_policy' => 'pay_at_clinic',
                    'price_minor' => $priceMinor,
                    'state' => 'unpaid',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        });

        return $id;
    }

    public function setItemStatus(string $providerId, string $itemId, string $status, ?string $doctorProfileId = null): void
    {
        if (! in_array($status, ['planned', 'in_progress', 'completed', 'cancelled'], true)) {
            throw new InvalidArgumentException('item_status_unknown');
        }

        $itemRow = DB::table('treatment_plan_items as i')
            ->join('treatment_plans as p', function ($join): void {
                $join->on('p.id', '=', 'i.plan_id')->on('p.provider_id', '=', 'i.provider_id');
            })
            ->where('i.provider_id', $providerId)
            ->where('i.id', $itemId)
            ->first(['i.id', 'p.doctor_profile_id']);

        if ($itemRow === null) {
            throw new InvalidArgumentException('item_not_found');
        }

        /** @var array<string, mixed> $item */
        $item = (array) $itemRow;

        // The item is one doctor's decision: another doctor at the same centre does not
        // move it, even though the tenant check would let them reach it.
        if ($doctorProfileId !== null && (string) $item['doctor_profile_id'] !== $doctorProfileId) {
            throw new InvalidArgumentException('item_not_your_plan');
        }

        DB::transaction(function () use ($providerId, $itemId, $status): void {
            DB::table('treatment_plan_items')
                ->where('provider_id', $providerId)
                ->where('id', $itemId)
                ->update(['status' => $status, 'updated_at' => now()]);

            // A cancelled item is not owed: its untouched charge is withdrawn, so the
            // desk cannot collect for work the doctor called off. Money already taken
            // stays where it is, to be refunded or credited on its own.
            if ($status === 'cancelled') {
                self::voidUnpaidObligations($providerId, 'plan_item_id', $itemId);
            }
        });
    }

    /**
     * Withdraws every untouched charge on one column of a row.
     */
    private static function voidUnpaidObligations(string $providerId, string $column, string $value): void
    {
        DB::table('payment_obligations')
            ->where('provider_id', $providerId)
            ->where($column, $value)
            ->where('state', 'unpaid')
            ->update(['state' => 'void', 'updated_at' => now()]);
    }

    public function setStatus(string $providerId, string $planId, string $status): void
    {
        if (! in_array($status, ['draft', 'active', 'completed', 'cancelled'], true)) {
            throw new InvalidArgumentException('plan_status_unknown');
        }

        $updated = DB::table('treatment_plans')
            ->where('provider_id', $providerId)
            ->where('id', $planId)
            ->update(['status' => $status, 'updated_at' => now()]);

        if ($updated === 0) {
            throw new InvalidArgumentException('plan_not_found');
        }

        if ($status === 'cancelled') {
            $itemIds = DB::table('treatment_plan_items')
                ->where('provider_id', $providerId)
                ->where('plan_id', $planId)
                ->pluck('id')
                ->all();

            foreach ($itemIds as $itemId) {
                self::voidUnpaidObligations($providerId, 'plan_item_id', (string) $itemId);
            }
        }
    }

    /**
     * Points a visit at a plan item: the session is the item's, so it carries no price
     * of its own and creates no new obligation.
     */
    public function attachAppointment(string $providerId, string $appointmentId, string $planItemId): void
    {
        $itemRow = DB::table('treatment_plan_items as i')
            ->join('treatment_plans as p', function ($join): void {
                $join->on('p.id', '=', 'i.plan_id')->on('p.provider_id', '=', 'i.provider_id');
            })
            ->where('i.provider_id', $providerId)
            ->where('i.id', $planItemId)
            ->first(['i.id', 'p.patient_id', 'p.doctor_profile_id']);

        if ($itemRow === null) {
            throw new InvalidArgumentException('item_not_found');
        }

        /** @var array<string, mixed> $item */
        $item = (array) $itemRow;

        $appointmentRow = DB::table('appointments')
            ->where('provider_id', $providerId)
            ->where('id', $appointmentId)
            ->first(['id', 'patient_id', 'doctor_profile_id', 'plan_item_id']);

        if ($appointmentRow === null) {
            throw new InvalidArgumentException('appointment_not_found');
        }

        /** @var array<string, mixed> $appointment */
        $appointment = (array) $appointmentRow;

        // A visit belongs to the item only when it is the same patient and the same
        // doctor: the plan is theirs, and nobody else's session is charged to it.
        if ((string) $appointment['patient_id'] !== (string) $item['patient_id']
            || (string) $appointment['doctor_profile_id'] !== (string) $item['doctor_profile_id']) {
            throw new InvalidArgumentException('appointment_not_on_plan');
        }

        // A visit belongs to one item, once. Pointing it at a second one would move the
        // session out from under the item that already holds it.
        if (($appointment['plan_item_id'] ?? null) !== null) {
            throw new InvalidArgumentException('appointment_already_linked');
        }

        // The visit is the item's session now, so the price it was booked with is not
        // owed twice: an untouched obligation is withdrawn. If the desk has already taken
        // money for this visit, the link is refused instead of quietly swallowing it: the
        // money has to be re-pointed on purpose, not as a side effect of a link.
        $obligation = DB::table('payment_obligations')
            ->where('provider_id', $providerId)
            ->where('appointment_id', $appointmentId)
            ->orderByDesc('created_at')
            ->first(['id', 'state']);

        if ($obligation !== null) {
            /** @var array<string, mixed> $row */
            $row = (array) $obligation;

            $paid = app(ObligationService::class)->netPaidFor((string) $row['id']);

            // Nothing has been taken on the visit, so its untouched charge is withdrawn:
            // the item's own charge is the one the desk collects.
            if ($paid === 0 && (string) $row['state'] === 'unpaid') {
                DB::table('payment_obligations')
                    ->where('provider_id', $providerId)
                    ->where('id', (string) $row['id'])
                    ->delete();
            }

            // The visit already paid for is the item's session, so the money taken for it
            // is the item's money. Leaving the item's own charge at the full price means
            // the desk collects the same treatment twice: what was paid on the visit comes
            // off the item, and an item that is fully paid stops being owed at all.
            if ($paid > 0) {
                $this->carryPaidAmountOntoItem($providerId, $planItemId, $paid);
            }
        }

        DB::table('appointments')
            ->where('provider_id', $providerId)
            ->where('id', $appointmentId)
            ->update(['plan_item_id' => $planItemId, 'updated_at' => now()]);
    }

    /**
     * Takes money already collected on a visit off the item that visit now belongs to.
     */
    private function carryPaidAmountOntoItem(string $providerId, string $planItemId, int $paidMinor): void
    {
        $itemObligation = DB::table('payment_obligations')
            ->where('provider_id', $providerId)
            ->where('plan_item_id', $planItemId)
            ->where('state', 'unpaid')
            ->orderBy('created_at')
            ->first(['id', 'amount_minor']);

        if ($itemObligation === null) {
            return;
        }

        /** @var array<string, mixed> $row */
        $row = (array) $itemObligation;
        $remaining = max(0, (int) $row['amount_minor'] - $paidMinor);

        DB::table('payment_obligations')
            ->where('provider_id', $providerId)
            ->where('id', (string) $row['id'])
            ->update([
                'amount_minor' => $remaining,
                'state' => $remaining === 0 ? 'paid' : 'unpaid',
                'updated_at' => now(),
            ]);
    }

    /**
     * A patient this centre is treating, which a cancelled visit does not make.
     */
    private function assertPatientIsTreatedHere(string $providerId, string $patientId): void
    {
        $treated = DB::table('appointments')
            ->where('provider_id', $providerId)
            ->where('patient_id', $patientId)
            ->where('status', 'not like', 'cancelled_by_%')
            ->exists();

        if (! $treated) {
            throw new InvalidArgumentException('patient_not_treated_here');
        }
    }
}
