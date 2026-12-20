<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use App\Services\TreatmentPlans;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * One treatment, one price.
 *
 * Linking a visit that was already paid for used to withdraw the visit's unpaid
 * obligation and leave the item's own obligation at the full price, so the desk collected
 * the same treatment twice. What was paid on the visit is now credited to the item.
 */
final class PlanItemPaidOnceTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_money_paid_on_the_visit_comes_off_the_item(): void
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $doctor = $this->makeDoctorProfile();
        $this->makeAffiliation($provider, $doctor, $branch);
        $service = $this->makeService($provider);
        $offering = $this->makeOffering($provider, $branch, $doctor, $service);
        $slot = $this->makeSlot($provider, $branch, $offering, 1, '2027-05-01 09:00:00');
        $patient = $this->makePatient();
        $appointment = $this->makeAppointment($provider, $branch, $offering, $doctor, $patient, $slot, '2027-05-01 09:00:00');
        $actor = $this->makeUser();

        $plans = app(TreatmentPlans::class);
        $plan = $plans->open($provider, $patient, $doctor, $branch, $actor);
        $item = $plans->addItem($provider, $plan, [
            'provider_service_id' => $service,
            'tooth_area' => null,
            'price_minor' => 30000,
            'sessions' => 2,
        ]);

        // The visit was collected at the desk: an obligation with money against it.
        $visitObligation = (string) Str::uuid();
        DB::table('payment_obligations')->insert([
            'id' => $visitObligation,
            'provider_id' => $provider,
            'appointment_id' => $appointment,
            'plan_item_id' => null,
            'amount_minor' => 10000,
            'currency' => 'EGP',
            'collection_policy' => 'pay_at_clinic',
            'price_minor' => 10000,
            'state' => 'paid',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('payment_transactions')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $provider,
            'obligation_id' => $visitObligation,
            'type' => 'payment',
            'amount_minor' => 10000,
            'currency' => 'EGP',
            'method' => 'cash',
            'occurred_at' => now(),
            'created_at' => now(),
        ]);

        $plans->attachAppointment($provider, $appointment, $item);

        // The item still owes its price minus what the visit already paid.
        $remaining = (int) DB::table('payment_obligations')
            ->where('provider_id', $provider)
            ->where('plan_item_id', $item)
            ->value('amount_minor');

        $this->assertSame(20000, $remaining);
    }
}
