<?php

declare(strict_types=1);

namespace Tests\Feature\Web;

use App\Livewire\TreatmentPlanScreen;
use App\Models\User;
use App\Reports\ProviderReports;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * The money sits on the plan item, not on the visit.
 *
 * Adding an item opens one obligation for the price agreed then. A follow-up visit
 * pointed at the item withdraws the price it was booked with, because the session is
 * the item's; money already taken on that visit stays on the ledger. A collection on
 * an item is revenue at the plan's branch.
 */
final class PlanMoneyTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_adding_an_item_opens_its_own_obligation(): void
    {
        $context = $this->context();

        Livewire::test(TreatmentPlanScreen::class, ['provider' => $context['provider'], 'appointment' => $context['appointment']])
            ->call('openPlan')
            ->set('itemServiceId', $context['service'])
            ->call('addItem');

        $item = (string) DB::table('treatment_plan_items')->where('provider_id', $context['provider'])->value('id');
        $obligation = (array) DB::table('payment_obligations')->where('plan_item_id', $item)->first();

        $this->assertNotEmpty($obligation);
        $this->assertSame(180000, (int) $obligation['amount_minor']);
        $this->assertSame(180000, (int) $obligation['price_minor']);
        $this->assertSame('unpaid', (string) $obligation['state']);
        $this->assertNull($obligation['appointment_id']);
    }

    public function test_linking_a_visit_withdraws_the_price_it_was_booked_with(): void
    {
        $context = $this->context();
        $visitObligation = $this->visitObligation($context['provider'], $context['appointment'], 'unpaid');

        Livewire::test(TreatmentPlanScreen::class, ['provider' => $context['provider'], 'appointment' => $context['appointment']])
            ->call('openPlan')
            ->set('itemServiceId', $context['service'])
            ->call('addItem');

        $item = (string) DB::table('treatment_plan_items')->where('provider_id', $context['provider'])->value('id');

        Livewire::test(TreatmentPlanScreen::class, ['provider' => $context['provider'], 'appointment' => $context['appointment']])
            ->set('linkChoice.'.$context['appointment'], $item)
            ->call('linkAppointment', $context['appointment']);

        $this->assertSame(0, DB::table('payment_obligations')->where('id', $visitObligation)->count());
        // The item's own obligation is untouched.
        $this->assertSame(1, DB::table('payment_obligations')->where('plan_item_id', $item)->count());
    }

    public function test_a_visit_that_was_already_paid_keeps_its_obligation(): void
    {
        $context = $this->context();
        $visitObligation = $this->visitObligation($context['provider'], $context['appointment'], 'paid');

        DB::table('payment_transactions')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $context['provider'],
            'obligation_id' => $visitObligation,
            'type' => 'payment',
            'amount_minor' => 25000,
            'currency' => 'EGP',
            'method' => 'cash',
            'idempotency_key_hash' => null,
            'actor_user_id' => null,
            'reason' => null,
            'occurred_at' => now(),
            'created_at' => now(),
        ]);

        Livewire::test(TreatmentPlanScreen::class, ['provider' => $context['provider'], 'appointment' => $context['appointment']])
            ->call('openPlan')
            ->set('itemServiceId', $context['service'])
            ->call('addItem');

        $item = (string) DB::table('treatment_plan_items')->where('provider_id', $context['provider'])->value('id');

        Livewire::test(TreatmentPlanScreen::class, ['provider' => $context['provider'], 'appointment' => $context['appointment']])
            ->set('linkChoice.'.$context['appointment'], $item)
            ->call('linkAppointment', $context['appointment']);

        $this->assertSame(1, DB::table('payment_obligations')->where('id', $visitObligation)->count());
    }

    public function test_an_item_collection_is_revenue_at_the_plans_branch(): void
    {
        $context = $this->context();

        Livewire::test(TreatmentPlanScreen::class, ['provider' => $context['provider'], 'appointment' => $context['appointment']])
            ->call('openPlan')
            ->set('itemServiceId', $context['service'])
            ->call('addItem');

        $item = (string) DB::table('treatment_plan_items')->where('provider_id', $context['provider'])->value('id');
        $obligation = (string) DB::table('payment_obligations')->where('plan_item_id', $item)->value('id');

        DB::table('payment_transactions')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $context['provider'],
            'obligation_id' => $obligation,
            'type' => 'payment',
            'amount_minor' => 180000,
            'currency' => 'EGP',
            'method' => 'cash',
            'idempotency_key_hash' => null,
            'actor_user_id' => null,
            'reason' => null,
            'occurred_at' => now(),
            'created_at' => now(),
        ]);

        /** @var array<string, mixed> $report */
        $report = (new ProviderReports)->revenue($context['provider'], [
            'from' => now()->subDay()->toDateString(),
            'to' => now()->addDay()->toDateString(),
        ]);

        /** @var array<int, array<string, mixed>> $totals */
        $totals = (array) $report['totals'];

        $collected = null;

        foreach ($totals as $total) {
            if ((string) $total['currency'] === 'EGP') {
                $collected = (int) $total['collected_minor'];
            }
        }

        $this->assertSame(180000, $collected);
    }

    private function visitObligation(string $provider, string $appointment, string $state): string
    {
        $id = (string) Str::uuid();

        DB::table('payment_obligations')->insert([
            'id' => $id,
            'provider_id' => $provider,
            'appointment_id' => $appointment,
            'amount_minor' => 25000,
            'currency' => 'EGP',
            'collection_policy' => 'pay_at_clinic',
            'price_minor' => 25000,
            'state' => $state,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $id;
    }

    /**
     * @return array<string, string>
     */
    private function context(): array
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $doctorUser = $this->makeUser();
        $doctor = $this->makeDoctorProfile($doctorUser);
        // The doctor works here: the plan screen refuses a doctor with no membership of
        // the centre, so the fixture has to hire them the way the centre does.
        $this->makeMembership($provider, $doctorUser);
        $this->makeAffiliation($provider, $doctor, $branch);

        $service = $this->makeService($provider, 'ENDO');
        DB::table('provider_services')->where('id', $service)->update([
            'kind' => 'treatment',
            'list_price_minor' => 180000,
            'default_sessions' => 3,
            'currency' => 'EGP',
        ]);

        $offering = $this->makeOffering($provider, $branch, $doctor, $service);
        $patient = $this->makePatient();
        $appointment = $this->makeAppointment($provider, $branch, $offering, $doctor, $patient, null);

        $this->actingAs(User::query()->findOrFail($doctorUser));

        return [
            'provider' => $provider,
            'branch' => $branch,
            'doctor' => $doctor,
            'service' => $service,
            'offering' => $offering,
            'patient' => $patient,
            'appointment' => $appointment,
        ];
    }
}
