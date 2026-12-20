<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use App\Booking\BookingService;
use App\Http\Controllers\Api\MarketplaceController;
use App\Livewire\ReceptionBooking;
use App\Models\User;
use App\Payments\ObligationService;
use App\Scheduling\DoctorApology;
use App\Scheduling\ScheduleRefused;
use App\Services\TreatmentPlans;
use App\Support\Money;
use App\Support\OfferingAddress;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Livewire\Livewire;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * One centre's screen does not reach into another's, and a price is not a float.
 *
 * Every case here is a finding from the independent review of the web surface: a plan
 * screen that read any patient, a plan that charged a stranger, a desk that booked into
 * any branch, a visit whose money was re-pointed, and money read through a float.
 */
final class SurfaceScopingTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_a_doctor_of_another_centre_cannot_open_the_plan_screen(): void
    {
        $mine = $this->centre();
        $theirs = $this->centre();

        $this->actingAs(User::query()->findOrFail($theirs['doctor_user']));

        $this->get(route('doctor.plan', ['provider' => $mine['provider'], 'appointment' => $mine['visit']]))
            ->assertForbidden();
    }

    public function test_the_plan_screen_does_not_draw_a_patient_the_centre_never_saw(): void
    {
        $mine = $this->centre();
        $theirs = $this->centre();

        $this->actingAs(User::query()->findOrFail($mine['doctor_user']));

        // A visit that is not this centre's is not a door to any patient at all.
        $this->get(route('doctor.plan', ['provider' => $mine['provider'], 'appointment' => $theirs['visit']]))
            ->assertNotFound();
    }

    public function test_a_plan_is_not_opened_for_a_patient_with_no_visit_here(): void
    {
        $mine = $this->centre();
        $stranger = $this->makePatient();

        $this->assertRefused(
            'patient_not_on_provider',
            fn () => app(TreatmentPlans::class)->open(
                $mine['provider'],
                $stranger,
                $mine['doctor'],
                $mine['branch'],
                $mine['doctor_user'],
            ),
        );
    }

    public function test_a_doctor_does_not_move_another_doctors_item(): void
    {
        $mine = $this->centre();
        $other = $this->centre();
        $plans = app(TreatmentPlans::class);

        $plan = $plans->open($mine['provider'], $mine['patient'], $mine['doctor'], $mine['branch'], $mine['doctor_user']);
        $item = $plans->addItem($mine['provider'], $plan, ['provider_service_id' => $mine['service']]);

        $this->assertRefused(
            'item_not_your_plan',
            fn () => $plans->setItemStatus($mine['provider'], $item, 'completed', $other['doctor']),
        );

        $this->assertSame('planned', (string) DB::table('treatment_plan_items')->where('id', $item)->value('status'));
    }

    public function test_a_visit_that_holds_money_is_not_moved_onto_an_item(): void
    {
        $mine = $this->centre();
        $plans = app(TreatmentPlans::class);

        $plan = $plans->open($mine['provider'], $mine['patient'], $mine['doctor'], $mine['branch'], $mine['doctor_user']);
        $item = $plans->addItem($mine['provider'], $plan, ['provider_service_id' => $mine['service']]);

        $visit = $this->makeAppointment(
            $mine['provider'],
            $mine['branch'],
            $mine['offering'],
            $mine['doctor'],
            $mine['patient'],
            null,
            CarbonImmutable::now('Africa/Cairo')->addDays(3)->utc()->toDateTimeString(),
            CarbonImmutable::now('Africa/Cairo')->addDays(3)->addMinutes(30)->utc()->toDateTimeString(),
        );

        $obligation = $this->obligation($mine['provider'], $visit, 25000);

        app(ObligationService::class)->record(
            $mine['provider'],
            $obligation,
            ObligationService::PAYMENT,
            25000,
            'cash',
            $mine['doctor_user'],
            'paid-visit',
        );

        $this->assertRefused(
            'appointment_money_taken',
            fn () => $plans->attachAppointment($mine['provider'], $visit, $item),
        );

        $this->assertNull(DB::table('appointments')->where('id', $visit)->value('plan_item_id'));
    }

    public function test_a_visit_is_linked_to_one_item_once(): void
    {
        $mine = $this->centre();
        $plans = app(TreatmentPlans::class);

        $plan = $plans->open($mine['provider'], $mine['patient'], $mine['doctor'], $mine['branch'], $mine['doctor_user']);
        $first = $plans->addItem($mine['provider'], $plan, ['provider_service_id' => $mine['service']]);
        $second = $plans->addItem($mine['provider'], $plan, ['provider_service_id' => $mine['service']]);

        $visit = $this->makeAppointment(
            $mine['provider'],
            $mine['branch'],
            $mine['offering'],
            $mine['doctor'],
            $mine['patient'],
            null,
            CarbonImmutable::now('Africa/Cairo')->addDays(4)->utc()->toDateTimeString(),
            CarbonImmutable::now('Africa/Cairo')->addDays(4)->addMinutes(30)->utc()->toDateTimeString(),
        );

        $plans->attachAppointment($mine['provider'], $visit, $first);

        $this->assertRefused(
            'appointment_already_linked',
            fn () => $plans->attachAppointment($mine['provider'], $visit, $second),
        );
    }

    public function test_a_cancelled_item_cannot_be_collected(): void
    {
        $mine = $this->centre();
        $plans = app(TreatmentPlans::class);

        $plan = $plans->open($mine['provider'], $mine['patient'], $mine['doctor'], $mine['branch'], $mine['doctor_user']);
        $item = $plans->addItem($mine['provider'], $plan, ['provider_service_id' => $mine['service'], 'price_minor' => 40000]);

        $obligation = (string) DB::table('payment_obligations')->where('plan_item_id', $item)->value('id');
        $this->assertNotSame('', $obligation);

        $plans->setItemStatus($mine['provider'], $item, 'cancelled', $mine['doctor']);

        $this->assertSame('void', (string) DB::table('payment_obligations')->where('id', $obligation)->value('state'));

        $outcome = app(ObligationService::class)->record(
            $mine['provider'],
            $obligation,
            ObligationService::PAYMENT,
            40000,
            'cash',
            $mine['doctor_user'],
            'cancelled-item',
        );

        $this->assertSame('conflict', $outcome->state);
        $this->assertSame('obligation_void', $outcome->reason);
    }

    public function test_the_desk_cannot_pick_a_patient_of_another_centre(): void
    {
        $mine = $this->centre();
        $theirs = $this->centre();

        $this->actingAs(User::query()->findOrFail($mine['desk_user']));

        Livewire::test(ReceptionBooking::class, ['provider' => $mine['provider'], 'branch' => $mine['branch']])
            ->call('choosePatient', $theirs['patient'])
            ->assertSet('patientId', null);
    }

    public function test_the_booking_page_is_the_branch_the_member_works_at(): void
    {
        $mine = $this->centre();
        $this->actingAs(User::query()->findOrFail($mine['desk_user']));

        $this->get(route('desk.booking', ['provider' => $mine['provider'], 'branch' => $mine['branch']]))
            ->assertOk();

        $this->get(route('desk.booking', ['provider' => $mine['provider'], 'branch' => $mine['other_branch']]))
            ->assertForbidden();
    }

    public function test_a_treatment_is_not_booked_as_a_visit(): void
    {
        $mine = $this->centre();
        DB::table('provider_services')->where('id', $mine['service'])->update(['kind' => 'treatment']);

        $result = app(BookingService::class)->book(
            $mine['provider'],
            $mine['slot'],
            $mine['patient'],
            $mine['patient_user'],
            'treatment-kind',
        );

        $this->assertSame('conflict', $result->status);
        $this->assertSame('service_requires_doctor', $result->reason);
    }

    public function test_the_marketplace_lists_only_what_a_patient_may_book(): void
    {
        $mine = $this->centre();

        $treatment = $this->makeService($mine['provider'], 'FILLING');
        DB::table('provider_services')->where('id', $treatment)->update(['kind' => 'treatment']);
        $this->makeOffering($mine['provider'], $mine['branch'], $mine['doctor'], $treatment);

        /** @var array<string, mixed> $body */
        $body = json_decode(
            (string) app(MarketplaceController::class)->offerings($mine['provider'])->getContent(),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );

        /** @var array<int, array<string, mixed>> $offerings */
        $offerings = $body['offerings'];

        // A treatment is never sold from the list, and a bookable option appears once:
        // this centre sells the same service through one doctor at two branches, so the
        // list is two options, not two copies of one.
        $this->assertNotContains($treatment, array_column($offerings, 'service_id'));

        $options = array_map(
            static fn (array $offering): string => implode('|', [
                (string) ($offering['service_id'] ?? ''),
                (string) ($offering['doctor_profile_id'] ?? ''),
                (string) ($offering['branch_id'] ?? ''),
            ]),
            $offerings,
        );

        $this->assertSame(
            count($options),
            count(array_unique($options)),
            'the same bookable option is listed twice: '.json_encode($options),
        );

        $this->assertCount(2, $offerings, 'listed: '.json_encode($options));

        $this->assertSame('direct', $offerings[0]['kind']);
    }

    public function test_an_apology_refuses_an_offering_of_another_centre(): void
    {
        $mine = $this->centre();
        $theirs = $this->centre();

        $this->expectException(ScheduleRefused::class);

        app(DoctorApology::class)->record(
            $mine['provider'],
            $theirs['offering'],
            $mine['doctor_user'],
            'doctor',
            CarbonImmutable::now('Africa/Cairo')->addDay()->startOfDay(),
            CarbonImmutable::now('Africa/Cairo')->addDay()->endOfDay(),
            null,
        );
    }

    public function test_a_branch_manager_sets_that_branch_hours_and_no_other(): void
    {
        $mine = $this->centre();

        $manager = $this->makeUser();
        $membership = $this->makeMembership($mine['provider'], $manager);
        $this->grantOn($mine['provider'], $membership, 'staff', $mine['branch']);

        $this->actingAs(User::query()->findOrFail($manager));

        $this->get(route('schedule', OfferingAddress::parts($mine['provider'], $mine['offering']) ?? []))
            ->assertOk();

        $this->get(route('schedule', OfferingAddress::parts($mine['provider'], $mine['other_offering']) ?? []))
            ->assertForbidden();
    }

    public function test_a_price_is_read_exactly_and_never_through_a_float(): void
    {
        $this->assertSame(1999, Money::toMinor('19.99'));
        $this->assertSame(125050, Money::toMinor('1,250.50'));
        $this->assertSame(100000, Money::toMinor('1000'));
        $this->assertSame(1050, Money::toMinor('10.5'));
        $this->assertNull(Money::toMinor('10.555'));
        $this->assertNull(Money::toMinor('abc'));
        $this->assertNull(Money::toMinor(''));
    }

    /**
     * @param  callable(): mixed  $work
     */
    private function assertRefused(string $reason, callable $work): void
    {
        try {
            $work();
        } catch (InvalidArgumentException $refused) {
            $this->assertSame($reason, $refused->getMessage());

            return;
        }

        $this->fail('The work was not refused: '.$reason);
    }

    /**
     * A capability that holds at one branch only.
     */
    private function grantOn(string $provider, string $membership, string $capability, string $branch): void
    {
        DB::table('provider_capability_assignments')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $provider,
            'membership_id' => $membership,
            'capability' => $capability,
            'branch_id' => $branch,
            'status' => 'active',
            'starts_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function obligation(string $provider, string $appointment, int $amountMinor): string
    {
        $id = (string) Str::uuid();

        DB::table('payment_obligations')->insert([
            'id' => $id,
            'provider_id' => $provider,
            'appointment_id' => $appointment,
            'plan_item_id' => null,
            'amount_minor' => $amountMinor,
            'currency' => 'EGP',
            'collection_policy' => 'pay_at_clinic',
            'price_minor' => $amountMinor,
            'state' => 'unpaid',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $id;
    }

    /**
     * One centre with a doctor, a desk clerk, a patient with a visit, and a second branch.
     *
     * @return array<string, string>
     */
    private function centre(): array
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider, 'MAIN');
        $otherBranch = $this->makeBranch($provider, 'SECOND');
        $service = $this->makeService($provider);
        $offering = $this->makeOffering($provider, $branch, $this->makeDoctorProfile(), $service);

        $doctor = (string) DB::table('doctor_service_branches')->where('id', $offering)->value('doctor_profile_id');
        $doctorUser = (string) DB::table('doctor_profiles')->where('id', $doctor)->value('user_id');

        $doctorMembership = $this->makeMembership($provider, $doctorUser);
        $this->makeCapabilityGrant($provider, $doctorMembership, 'clinical');

        $deskUser = $this->makeUser();
        $deskMembership = $this->makeMembership($provider, $deskUser);
        // The grant is this branch's, which is how a desk clerk is actually employed.
        $this->grantOn($provider, $deskMembership, 'operations', $branch);

        $patientUser = $this->makeUser();
        $patient = $this->makePatient($patientUser);

        $visit = $this->makeAppointment(
            $provider,
            $branch,
            $offering,
            $doctor,
            $patient,
            null,
            CarbonImmutable::now('Africa/Cairo')->subDays(2)->utc()->toDateTimeString(),
            CarbonImmutable::now('Africa/Cairo')->subDays(2)->addMinutes(30)->utc()->toDateTimeString(),
        );

        $otherOffering = $this->makeOffering($provider, $otherBranch, $doctor, $service);

        $schedule = $this->makeSchedule($provider, $offering, 1);
        $slot = $this->makeSlot(
            $provider,
            $branch,
            $offering,
            1,
            CarbonImmutable::now('Africa/Cairo')->addDays(2)->setTime(10, 0)->utc()->toDateTimeString(),
        );

        return [
            'provider' => $provider,
            'branch' => $branch,
            'other_branch' => $otherBranch,
            'service' => $service,
            'offering' => $offering,
            'other_offering' => $otherOffering,
            'schedule' => $schedule,
            'slot' => $slot,
            'doctor' => $doctor,
            'doctor_user' => $doctorUser,
            'desk_user' => $deskUser,
            'patient' => $patient,
            'patient_user' => $patientUser,
            'visit' => $visit,
        ];
    }
}
