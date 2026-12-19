<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Booking\BookingService;
use App\Livewire\ReceptionDesk;
use App\Models\User;
use App\Payments\ObligationService;
<<<<<<< ours
<<<<<<< ours
=======
use App\Support\Display;
use Carbon\CarbonImmutable;
>>>>>>> theirs
=======
use App\Support\Display;
use Carbon\CarbonImmutable;
>>>>>>> theirs
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * G-06, decided by the owner on 19 December 2026: collection first.
 *
 * The order of a visit is arrival, the payment, the start, the doctor's note, the
 * close. These tests hold the two ends of it: a visit does not start before its money
 * is recorded, and it cannot be closed before it starts. The money is the ledger's, so
 * every test records it the way the desk does rather than writing a state column.
 */
final class PaymentBeforeVisitTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_a_visit_does_not_start_before_the_payment_is_recorded(): void
    {
        $context = $this->context();
        $appointment = $this->book($context);

        $this->actingAsMember($context, ['operations', 'finance']);

        $base = '/api/v1/providers/'.$context['provider'].'/appointments/'.$appointment;

        $this->postJson($base.'/check-in')->assertOk()->assertJsonPath('status', 'checked_in');

        // The doctor cannot start on money the clinic has not taken, and the refusal
        // leaves the visit where it was rather than moving it and reporting a problem.
        $this->postJson($base.'/start')
            ->assertStatus(409)
            ->assertJsonPath('reason', 'payment_not_collected');

        $this->assertSame('checked_in', (string) DB::table('appointments')->where('id', $appointment)->value('status'));

        $this->pay($context, $appointment);

        $this->postJson($base.'/start')->assertOk()->assertJsonPath('status', 'in_progress');
        $this->postJson($base.'/complete')->assertOk()->assertJsonPath('status', 'completed');
    }

    public function test_a_visit_cannot_be_closed_before_it_starts(): void
    {
        $context = $this->context();
        $appointment = $this->book($context);

        $this->actingAsMember($context, ['operations', 'finance']);

        $base = '/api/v1/providers/'.$context['provider'].'/appointments/'.$appointment;

        $this->postJson($base.'/check-in')->assertOk();
        $this->pay($context, $appointment);

        // Paid is not started: the close belongs to the end of a visit that ran.
        $this->postJson($base.'/complete')
            ->assertStatus(409)
            ->assertJsonPath('reason', 'transition_not_allowed');

        $this->assertSame('checked_in', (string) DB::table('appointments')->where('id', $appointment)->value('status'));
    }

    public function test_a_visit_with_nothing_to_collect_still_starts(): void
    {
        // A row older than obligations, or a free offering: there is no money behind it,
        // so the gate has nothing to hold.
        $context = $this->context();
        $appointment = $this->makeAppointment(
            $context['provider'],
            $context['branch'],
            $context['offering'],
            $context['doctor'],
            $context['patient'],
            null,
            '2027-07-05 09:00:00',
            '2027-07-05 09:30:00',
        );

        DB::table('appointments')->where('id', $appointment)->update(['status' => 'checked_in']);

        $this->actingAsMember($context, ['operations', 'finance']);

        $this->postJson('/api/v1/providers/'.$context['provider'].'/appointments/'.$appointment.'/start')
            ->assertOk()
            ->assertJsonPath('status', 'in_progress');
    }

    public function test_the_doctor_sees_an_unpaid_visit_as_not_ready_to_start(): void
    {
        $context = $this->context();
        $appointment = $this->book($context);

        DB::table('appointments')->where('id', $appointment)->update(['status' => 'checked_in']);

        $this->actingAsDoctor($context['doctor']);

        $this->getJson('/api/v1/me/doctor/appointments')
            ->assertOk()
            ->assertJsonPath('data.0.id', $appointment)
            ->assertJsonPath('data.0.payment_state', 'unpaid')
            ->assertJsonPath('data.0.ready_to_start', false);

        $this->pay($context, $appointment);

        $this->getJson('/api/v1/me/doctor/appointments')
            ->assertOk()
            ->assertJsonPath('data.0.payment_state', 'paid')
            ->assertJsonPath('data.0.ready_to_start', true);
    }

<<<<<<< ours
<<<<<<< ours
=======
=======
>>>>>>> theirs
    public function test_the_desk_shows_what_is_due_and_offers_collection(): void
    {
        $context = $this->context();

        // The desk works today's list, so the visit has to be today's.
        $appointment = $this->makeAppointment(
            $context['provider'],
            $context['branch'],
            $context['offering'],
            $context['doctor'],
            $context['patient'],
            null,
            $this->todayAt(9),
            $this->todayAt(9, 30),
        );

        ObligationService::createForAppointment(
            $context['provider'],
            $appointment,
            25000,
            'EGP',
            'pay_at_clinic',
            $context['member'],
        );

        $this->actingAsMember($context, ['operations', 'finance']);

        Livewire::test(ReceptionDesk::class, ['provider' => $context['provider'], 'branch' => $context['branch']])
            ->assertSee(__('app.desk.due'))
            ->assertSee(Display::money(25000))
            ->assertSee(__('app.desk.collect'));
    }

<<<<<<< ours
>>>>>>> theirs
=======
>>>>>>> theirs
    public function test_the_desk_collects_the_payment_and_the_visit_starts(): void
    {
        $context = $this->context();
        $appointment = $this->book($context);
        DB::table('appointments')->where('id', $appointment)->update(['status' => 'checked_in']);

        $this->actingAsMember($context, ['operations', 'finance']);

<<<<<<< ours
<<<<<<< ours
        Livewire::test(ReceptionDesk::class, ['provider' => $context['provider'], 'branch' => $context['branch']])
            ->call('collect', $appointment)
            ->assertSee(__('app.desk.collected'));

=======
=======
>>>>>>> theirs
        // The desk action itself, without the browser round trip: what it decides is
        // the money, and the transition it unlocks is the lifecycle's.
        $desk = $this->desk($context);
        $desk->collect($appointment, app(ObligationService::class));

        $this->assertSame(__('app.desk.collected'), $desk->notice);
        $this->assertNull($desk->refusal);
<<<<<<< ours
>>>>>>> theirs
=======
>>>>>>> theirs
        $this->assertSame(
            'paid',
            (string) DB::table('payment_obligations')->where('appointment_id', $appointment)->value('state')
        );

        // The money the desk took is the amount the booking snapshotted.
        $this->assertSame(
            25000,
            (int) DB::table('payment_transactions')->where('obligation_id', $this->obligationFor($appointment))->sum('amount_minor')
        );

<<<<<<< ours
<<<<<<< ours
        Livewire::test(ReceptionDesk::class, ['provider' => $context['provider'], 'branch' => $context['branch']])
            ->call('act', $appointment, 'start')
            ->assertSee(__('app.desk.done.start'));
=======
=======
>>>>>>> theirs
        // Collecting twice does not take the money twice: the second press is a notice.
        $desk->collect($appointment, app(ObligationService::class));
        $this->assertSame(__('app.desk.already_paid'), $desk->notice);
        $this->assertSame(
            1,
            DB::table('payment_transactions')->where('obligation_id', $this->obligationFor($appointment))->count()
        );

        $this->postJson('/api/v1/providers/'.$context['provider'].'/appointments/'.$appointment.'/start')
            ->assertOk()
            ->assertJsonPath('status', 'in_progress');
<<<<<<< ours
>>>>>>> theirs
=======
>>>>>>> theirs

        $this->assertSame('in_progress', (string) DB::table('appointments')->where('id', $appointment)->value('status'));
    }

    public function test_a_member_without_the_finance_grant_cannot_collect_at_the_desk(): void
    {
        $context = $this->context();
        $appointment = $this->book($context);

        $this->actingAsMember($context, ['operations']);

<<<<<<< ours
<<<<<<< ours
        Livewire::test(ReceptionDesk::class, ['provider' => $context['provider'], 'branch' => $context['branch']])
            ->call('collect', $appointment)
            ->assertSee(__('app.refusals.finance_forbidden'));

=======
=======
>>>>>>> theirs
        $desk = $this->desk($context);
        $desk->collect($appointment, app(ObligationService::class));

        $this->assertSame(__('app.refusals.finance_forbidden'), $desk->refusal);
<<<<<<< ours
>>>>>>> theirs
=======
>>>>>>> theirs
        $this->assertSame(
            'unpaid',
            (string) DB::table('payment_obligations')->where('appointment_id', $appointment)->value('state')
        );
    }

    /**
<<<<<<< ours
<<<<<<< ours
=======
=======
>>>>>>> theirs
     * The desk component with its two properties set, as the route sets them.
     *
     * The actions are called directly here: what this test holds is the decision the
     * desk makes, and ReceptionDeskTest already covers the screen and its grants.
     *
     * @param  array<string, string>  $context
     */
    private function desk(array $context): ReceptionDesk
    {
        $desk = new ReceptionDesk();
        $desk->provider = $context['provider'];
        $desk->branch = $context['branch'];

        return $desk;
    }

    /**
<<<<<<< ours
>>>>>>> theirs
=======
>>>>>>> theirs
     * Record the money the way the desk does: through the ledger, for the full amount.
     *
     * @param  array<string, string>  $context
     */
    private function pay(array $context, string $appointment): void
    {
        $outcome = (new ObligationService)->record(
            $context['provider'],
            $this->obligationFor($appointment),
            ObligationService::PAYMENT,
            25000,
            'cash',
            $context['member'],
            'cash-'.$appointment,
        );

        $this->assertTrue($outcome->isSuccess());
    }

    private function obligationFor(string $appointmentId): string
    {
        return (string) DB::table('payment_obligations')->where('appointment_id', $appointmentId)->value('id');
    }

    /**
     * @param  array<string, string>  $context
     */
    private function book(array $context): string
    {
        $result = (new BookingService)->book(
            $context['provider'],
            $context['slot'],
            $context['patient'],
            $context['member'],
            (string) Str::uuid(),
        );

        $this->assertTrue($result->isSuccess());

        return (string) $result->appointmentId;
    }

    /**
     * @return array{provider: string, branch: string, doctor: string, offering: string, slot: string, patient: string, member: string}
     */
    private function context(): array
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $service = $this->makeService($provider);
        $doctor = $this->makeDoctorProfile();

        $offering = (string) Str::uuid();
        DB::table('doctor_service_branches')->insert([
            'id' => $offering,
            'provider_id' => $provider,
            'branch_id' => $branch,
            'doctor_profile_id' => $doctor,
            'provider_service_id' => $service,
            'booking_mode' => 'instant',
            'duration_minutes' => 30,
            'price_minor' => 25000,
            'currency' => 'EGP',
            'collection_policy' => 'pay_at_clinic',
            'status' => 'active',
        ]);

        return [
            'provider' => $provider,
            'branch' => $branch,
            'doctor' => $doctor,
            'offering' => $offering,
            'slot' => $this->makeSlot($provider, $branch, $offering, 1, '2027-07-01 09:00:00'),
            'patient' => $this->makePatient(),
            'member' => $this->makeUser(),
        ];
    }

    /**
     * The member signs in over HTTP with the capabilities this test needs.
     *
     * @param  array<string, string>  $context
     * @param  array<int, string>  $capabilities
     */
    private function actingAsMember(array $context, array $capabilities): void
    {
        $membership = $this->makeMembership($context['provider'], $context['member']);

        foreach ($capabilities as $capability) {
            $this->makeCapabilityGrant($context['provider'], $membership, $capability);
        }

<<<<<<< ours
<<<<<<< ours
        $this->actingAs(User::query()->findOrFail($context['member']));
        $this->authenticate($context['member']);
=======
=======
>>>>>>> theirs
        // The API routes read the bearer token; the desk screen reads the web guard.
        // The token goes first because authenticate() forgets the resolved guards.
        $this->authenticate($context['member']);
        $this->actingAs(User::query()->findOrFail($context['member']));
<<<<<<< ours
>>>>>>> theirs
=======
>>>>>>> theirs
    }

    private function actingAsDoctor(string $doctorProfileId): void
    {
        $userId = (string) DB::table('doctor_profiles')->where('id', $doctorProfileId)->value('user_id');

        $this->authenticate($userId);
    }

<<<<<<< ours
<<<<<<< ours
=======
=======
>>>>>>> theirs
    /** The desk works on today's appointments, so a rendered row has to be today's. */
    private function todayAt(int $hour, int $minute = 0): string
    {
        return CarbonImmutable::now('Africa/Cairo')->startOfDay()->setTime($hour, $minute)->utc()->toDateTimeString();
    }

<<<<<<< ours
>>>>>>> theirs
=======
>>>>>>> theirs
    private function authenticate(string $userId): void
    {
        $user = User::query()->findOrFail($userId);

        $this->app['auth']->forgetGuards();

        $this->withToken((string) $user->createToken('payment-before-visit-test')->plainTextToken);
    }
}
