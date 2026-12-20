<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Booking\BookingService;
use App\Livewire\ReceptionDesk;
use App\Models\User;
use App\Payments\ObligationService;
use App\Support\Display;
use Carbon\CarbonImmutable;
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

    public function test_the_desk_shows_what_is_due_and_offers_collection(): void
    {
        $context = $this->context();

        // The desk works today's list, so the visit has to be today's - and still ahead,
        // because a visit whose time has passed leaves the list.
        $this->travelTo(CarbonImmutable::now('Africa/Cairo')->startOfDay()->setTime(8, 0));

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
            'cash',
            $context['member'],
        );

        $this->actingAsMember($context, ['operations', 'finance']);

        Livewire::test(ReceptionDesk::class, ['provider' => $context['provider'], 'branch' => $context['branch']])
            ->assertSee(__('app.desk.due'))
            ->assertSee(Display::money(25000))
            ->assertSee(__('app.desk.collect'));
    }

    public function test_the_desk_collects_the_payment_and_the_visit_starts(): void
    {
        $context = $this->context();
        $appointment = $this->book($context);
        DB::table('appointments')->where('id', $appointment)->update(['status' => 'checked_in']);

        $this->actingAsMember($context, ['operations', 'finance']);

        // The desk action itself, without the browser round trip: what it decides is
        // the money, and the transition it unlocks is the lifecycle's.
        $desk = $this->desk($context);
        $desk->collect($appointment, app(ObligationService::class));

        $this->assertSame(__('app.desk.collected'), $desk->notice);
        $this->assertNull($desk->refusal);
        $this->assertSame(
            'paid',
            (string) DB::table('payment_obligations')->where('appointment_id', $appointment)->value('state')
        );

        // The money the desk took is the amount the booking snapshotted.
        $this->assertSame(
            25000,
            (int) DB::table('payment_transactions')->where('obligation_id', $this->obligationFor($appointment))->sum('amount_minor')
        );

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

        $this->assertSame('in_progress', (string) DB::table('appointments')->where('id', $appointment)->value('status'));
    }

    public function test_a_second_collection_after_a_refund_is_recorded_again(): void
    {
        $context = $this->context();
        $appointment = $this->book($context);

        $this->actingAsMember($context, ['operations', 'finance']);

        $obligation = $this->obligationFor($appointment);
        $obligations = app(ObligationService::class);

        $desk = $this->desk($context);
        $desk->collect($appointment, $obligations);
        $this->assertSame(1, DB::table('payment_transactions')->where('obligation_id', $obligation)->count());

        // The clinic gives the money back and takes it again. The second collection is a
        // new ledger entry: the idempotency key moved with the collection, so it is not
        // swallowed as a replay of the first.
        $obligations->record($context['provider'], $obligation, ObligationService::REFUND, 25000, 'cash', $context['member'], 'refund-'.$appointment);

        $desk->collect($appointment, $obligations);

        $this->assertSame(3, DB::table('payment_transactions')->where('obligation_id', $obligation)->count());
        $this->assertSame('paid', (string) DB::table('payment_obligations')->where('appointment_id', $appointment)->value('state'));
    }

    public function test_a_member_without_the_finance_grant_cannot_collect_at_the_desk(): void
    {
        $context = $this->context();
        $appointment = $this->book($context);

        $this->actingAsMember($context, ['operations']);

        $desk = $this->desk($context);
        $desk->collect($appointment, app(ObligationService::class));

        $this->assertSame(__('app.refusals.finance_forbidden'), $desk->refusal);
        $this->assertSame(
            'unpaid',
            (string) DB::table('payment_obligations')->where('appointment_id', $appointment)->value('state')
        );
    }

    /**
     * The desk component with its two properties set, as the route sets them.
     *
     * The actions are called directly here: what this test holds is the decision the
     * desk makes, and ReceptionDeskTest already covers the screen and its grants.
     *
     * @param  array<string, string>  $context
     */
    private function desk(array $context): ReceptionDesk
    {
        $desk = new ReceptionDesk;
        $desk->provider = $context['provider'];
        $desk->branch = $context['branch'];

        return $desk;
    }

    /**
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
        $result = (app(BookingService::class))->book(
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

        // The API routes read the bearer token; the desk screen reads the web guard.
        // The token goes first because authenticate() forgets the resolved guards.
        $this->authenticate($context['member']);
        $this->actingAs(User::query()->findOrFail($context['member']));
    }

    private function actingAsDoctor(string $doctorProfileId): void
    {
        $userId = (string) DB::table('doctor_profiles')->where('id', $doctorProfileId)->value('user_id');

        $this->authenticate($userId);
    }

    /** The desk works on today's appointments, so a rendered row has to be today's. */
    private function todayAt(int $hour, int $minute = 0): string
    {
        return CarbonImmutable::now('Africa/Cairo')->startOfDay()->setTime($hour, $minute)->utc()->toDateTimeString();
    }

    private function authenticate(string $userId): void
    {
        $user = User::query()->findOrFail($userId);

        $this->app['auth']->forgetGuards();

        $this->withToken((string) $user->createToken('payment-before-visit-test')->plainTextToken);
    }

    public function test_the_desk_takes_part_of_the_amount_with_its_own_method_and_audits_it(): void
    {
        $context = $this->context();
        $appointment = $this->book($context);
        $obligation = $this->obligationFor($appointment);

        $this->actingAsMember($context, ['operations', 'finance']);

        // A part of what is owed, on a card, with a note the desk typed.
        $desk = $this->desk($context);
        $desk->startCollect($appointment, app(ObligationService::class));

        $this->assertSame($appointment, $desk->collecting);
        $this->assertSame('250.00', $desk->collectAmount, 'The field opens at what is still owed.');

        $desk->collectAmount = '100.00';
        $desk->collectMethod = 'visa';
        $desk->collectNote = 'دفع جزء بالكارد';
        $desk->collect($appointment, app(ObligationService::class));

        $this->assertNull($desk->refusal);
        $this->assertNull($desk->collecting, 'The panel closes once the money is recorded.');

        $transaction = DB::table('payment_transactions')
            ->where('obligation_id', $obligation)
            ->where('type', 'payment')
            ->first();

        $this->assertNotNull($transaction);
        $this->assertSame(10000, (int) $transaction->amount_minor);
        $this->assertSame('visa', (string) $transaction->method);
        $this->assertNotNull($transaction->actor_user_id);

        // Partly paid, still owing the rest: the state is the ledger's, not the screen's.
        $this->assertSame(
            'partially_paid',
            (string) DB::table('payment_obligations')->where('id', $obligation)->value('state'),
        );

        // And the trail says who took it, how much and how.
        $this->assertNotNull(DB::table('provider_audit_log')
            ->where('provider_id', $context['provider'])
            ->where('action', 'payment.collected')
            ->where('entity_id', $obligation)
            ->first());
    }

    public function test_an_amount_over_what_is_owed_is_refused_and_records_nothing(): void
    {
        $context = $this->context();
        $appointment = $this->book($context);
        $obligation = $this->obligationFor($appointment);

        $this->actingAsMember($context, ['operations', 'finance']);

        $desk = $this->desk($context);
        $desk->startCollect($appointment, app(ObligationService::class));
        $desk->collectAmount = '9999';
        $desk->collect($appointment, app(ObligationService::class));

        $this->assertSame(__('app.desk.amount_invalid'), $desk->refusal);
        $this->assertSame(
            0,
            DB::table('payment_transactions')->where('obligation_id', $obligation)->count(),
        );
        $this->assertSame(
            'unpaid',
            (string) DB::table('payment_obligations')->where('id', $obligation)->value('state'),
        );
    }

    public function test_the_receipt_is_read_from_the_ledger_and_prints_what_was_collected(): void
    {
        $context = $this->context();
        $appointment = $this->book($context);
        $obligation = $this->obligationFor($appointment);

        $this->actingAsMember($context, ['operations', 'finance']);

        // Part of the money at the desk, on a card.
        $desk = $this->desk($context);
        $desk->startCollect($appointment, app(ObligationService::class));
        $desk->collectAmount = '100.00';
        $desk->collectMethod = 'visa';
        $desk->collect($appointment, app(ObligationService::class));

        $response = $this->get('/app/'.$context['provider'].'/appointments/'.$appointment.'/receipt');

        $response->assertOk();
        $response->assertSee(__('app.receipt.title'));
        // The amount taken, as the ledger has it - and never a figure nobody collected.
        $response->assertSee('100.00');
        $response->assertSee(__('app.receipt.types.payment'));

        $this->assertSame(
            10000,
            (int) DB::table('payment_transactions')->where('obligation_id', $obligation)->sum('amount_minor'),
        );
    }

    public function test_a_member_without_the_money_grants_cannot_open_the_receipt(): void
    {
        $context = $this->context();
        $appointment = $this->book($context);

        $this->actingAsMember($context, ['operations']);

        $this->get('/app/'.$context['provider'].'/appointments/'.$appointment.'/receipt')->assertForbidden();
    }
}
