<?php

declare(strict_types=1);

namespace Tests\Feature\Web;

use App\Livewire\TreatmentPlanScreen;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * The plan is the doctor's: they open it after the examination, set what each item
 * costs once, and point a follow-up visit at the item it belongs to. A session carries
 * no price of its own, and the patient approves nothing.
 */
final class TreatmentPlanTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_a_doctor_opens_a_plan_and_adds_a_priced_item(): void
    {
        $context = $this->context();

        Livewire::test(TreatmentPlanScreen::class, ['provider' => $context['provider'], 'appointment' => $context['appointment']])
            ->call('openPlan')
            ->assertSee(__('app.plan.opened'))
            ->set('itemServiceId', $context['service'])
            ->set('itemTooth', 'ضرس 6')
            ->call('addItem')
            ->assertSee(__('app.plan.item_added'));

        $plan = (array) DB::table('treatment_plans')->where('provider_id', $context['provider'])->first();

        $this->assertNotEmpty($plan);
        $this->assertSame('active', (string) $plan['status']);
        $this->assertSame($context['doctor'], (string) $plan['doctor_profile_id']);
        $this->assertSame($context['patient'], (string) $plan['patient_id']);

        $item = (array) DB::table('treatment_plan_items')->where('provider_id', $context['provider'])->first();

        $this->assertNotEmpty($item);
        // The price and the visits are copied from the centre's service, once.
        $this->assertSame(180000, (int) $item['price_minor']);
        $this->assertSame(3, (int) $item['sessions']);
        $this->assertSame('ضرس 6', (string) $item['tooth_area']);
        $this->assertSame('planned', (string) $item['status']);
    }

    public function test_a_visit_is_pointed_at_an_item_and_carries_no_new_charge(): void
    {
        $context = $this->context();

        Livewire::test(TreatmentPlanScreen::class, ['provider' => $context['provider'], 'appointment' => $context['appointment']])
            ->call('openPlan')
            ->set('itemServiceId', $context['service'])
            ->call('addItem');

        $item = (string) DB::table('treatment_plan_items')->where('provider_id', $context['provider'])->value('id');
        $obligationsBefore = DB::table('payment_obligations')->count();

        Livewire::test(TreatmentPlanScreen::class, ['provider' => $context['provider'], 'appointment' => $context['appointment']])
            ->set('linkChoice.'.$context['appointment'], $item)
            ->call('linkAppointment', $context['appointment'])
            ->assertSee(__('app.plan.visit_linked'));

        $appointment = (array) DB::table('appointments')->where('id', $context['appointment'])->first();

        $this->assertSame($item, (string) $appointment['plan_item_id']);
        // A session is the item's, so nothing new is owed for it.
        $this->assertSame($obligationsBefore, DB::table('payment_obligations')->count());
    }

    public function test_a_visit_that_is_not_this_patients_is_refused(): void
    {
        $context = $this->context();
        $otherPatient = $this->makePatient();
        $other = $this->makeAppointment(
            $context['provider'],
            $context['branch'],
            $context['offering'],
            $context['doctor'],
            $otherPatient,
            null,
        );

        Livewire::test(TreatmentPlanScreen::class, ['provider' => $context['provider'], 'appointment' => $context['appointment']])
            ->call('openPlan')
            ->set('itemServiceId', $context['service'])
            ->call('addItem');

        $item = (string) DB::table('treatment_plan_items')->where('provider_id', $context['provider'])->value('id');

        Livewire::test(TreatmentPlanScreen::class, ['provider' => $context['provider'], 'appointment' => $context['appointment']])
            ->set('linkChoice.'.$other, $item)
            ->call('linkAppointment', $other)
            ->assertSee(__('app.plan.refusals.appointment_not_on_plan'));

        $this->assertNull(DB::table('appointments')->where('id', $other)->value('plan_item_id'));
    }

    public function test_only_a_doctor_opens_the_plan_screen(): void
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $doctor = $this->makeDoctorProfile($this->makeUser());
        $service = $this->makeService($provider, 'ENDO');
        $offering = $this->makeOffering($provider, $branch, $doctor, $service);
        $patient = $this->makePatient();
        $appointment = $this->makeAppointment($provider, $branch, $offering, $doctor, $patient, null);

        // A member of the centre, but not a doctor: the plan is a doctor's screen.
        $user = $this->makeUser();
        $this->makeMembership($provider, $user);
        $this->actingAs(User::query()->findOrFail($user));

        $this->get('/app/doctor/'.$provider.'/appointments/'.$appointment.'/plan')->assertForbidden();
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
