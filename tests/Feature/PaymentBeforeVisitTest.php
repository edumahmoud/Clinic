<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Booking\AppointmentHistory;
use App\Booking\BookingService;
use App\Models\User;
use App\Payments\ObligationService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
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
        // Arriving the patient is the desk's; starting is the visit's own doctor's.
        $this->actingAsDoctor($context);

        $this->postJson($base.'/start')
            ->assertStatus(409)
            ->assertJsonPath('reason', 'payment_not_collected');

        $this->assertSame('checked_in', (string) DB::table('appointments')->where('id', $appointment)->value('status'));

        $this->actingAsMember($context, ['operations', 'finance']);
        $this->pay($context, $appointment);

        $this->actingAsDoctor($context);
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

        // Paid is not started: the close belongs to the end of a visit that ran, and it
        // is the visit's own doctor who asks for it.
        $this->actingAsDoctor($context);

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

        // Starting a visit is the visit's own doctor's decision, not the desk's: the desk
        // holds operations and finance and still cannot start somebody else's visit.
        $this->actingAsDoctor($context);

        $this->postJson('/api/v1/providers/'.$context['provider'].'/appointments/'.$appointment.'/start')
            ->assertOk()
            ->assertJsonPath('status', 'in_progress');
    }

    public function test_the_desk_cannot_start_a_visit_that_is_not_theirs_to_move(): void
    {
        $context = $this->context();
        $appointment = $this->book($context);
        DB::table('appointments')->where('id', $appointment)->update(['status' => 'checked_in']);

        // The desk holds operations and finance, and the row still says can.start is false
        // for them. The server has to say the same thing the row says.
        $this->actingAsMember($context, ['operations', 'finance']);

        $this->postJson('/api/v1/providers/'.$context['provider'].'/appointments/'.$appointment.'/start')
            ->assertForbidden();

        $this->postJson('/api/v1/providers/'.$context['provider'].'/appointments/'.$appointment.'/complete')
            ->assertForbidden();

        $this->assertSame('checked_in', (string) DB::table('appointments')->where('id', $appointment)->value('status'));
    }

    public function test_the_doctor_sees_an_unpaid_visit_as_not_ready_to_start(): void
    {
        $context = $this->context();
        $appointment = $this->book($context);

        DB::table('appointments')->where('id', $appointment)->update(['status' => 'checked_in']);

        $this->actingAsDoctor($context);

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
            'web',
            AppointmentHistory::PROVIDER,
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
    public function test_the_desk_collects_the_payment_and_the_visit_starts(): void
    {
        $context = $this->context();
        $appointment = $this->book($context);
        $obligation = $this->obligationFor($appointment);
        DB::table('appointments')->where('id', $appointment)->update(['status' => 'checked_in']);

        $this->actingAsMember($context, ['operations', 'finance']);

        $this->postJson($this->payPath($context, $obligation), ['amount_minor' => 25000, 'method' => 'cash'], ['Idempotency-Key' => 'desk-collect-'.$appointment])
            ->assertCreated()
            ->assertJsonPath('state', 'paid');

        // The money the desk took is the amount the booking snapshotted.
        $this->assertSame(
            25000,
            (int) DB::table('payment_transactions')->where('obligation_id', $obligation)->sum('amount_minor')
        );

        // Collecting twice does not take the money twice: the same key is the same press.
        $this->postJson($this->payPath($context, $obligation), ['amount_minor' => 25000, 'method' => 'cash'], ['Idempotency-Key' => 'desk-collect-'.$appointment])
            ->assertOk()
            ->assertJsonPath('replayed', true);

        $this->assertSame(1, DB::table('payment_transactions')->where('obligation_id', $obligation)->count());

        // The money is in, so the visit may start - and the person who starts it is the
        // visit's own doctor, not the desk that took the money.
        $this->actingAsDoctor($context);

        $this->postJson('/api/v1/providers/'.$context['provider'].'/appointments/'.$appointment.'/start')
            ->assertOk()
            ->assertJsonPath('status', 'in_progress');

        $this->assertSame('in_progress', (string) DB::table('appointments')->where('id', $appointment)->value('status'));
    }

    public function test_a_second_collection_after_a_refund_is_recorded_again(): void
    {
        $context = $this->context();
        $appointment = $this->book($context);
        $obligation = $this->obligationFor($appointment);

        $this->actingAsMember($context, ['operations', 'finance']);

        $this->postJson($this->payPath($context, $obligation), ['amount_minor' => 25000, 'method' => 'cash'], ['Idempotency-Key' => 'first-'.$appointment])
            ->assertCreated();

        $this->postJson('/api/v1/providers/'.$context['provider'].'/obligations/'.$obligation.'/refunds', ['amount_minor' => 25000, 'method' => 'cash'], ['Idempotency-Key' => 'refund-'.$appointment])
            ->assertCreated();

        // The clinic gave the money back and takes it again. The second collection is a
        // new ledger entry: its own key, so it is not swallowed as a replay of the first.
        $this->postJson($this->payPath($context, $obligation), ['amount_minor' => 25000, 'method' => 'cash'], ['Idempotency-Key' => 'again-'.$appointment])
            ->assertCreated()
            ->assertJsonPath('state', 'paid');

        $this->assertSame(3, DB::table('payment_transactions')->where('obligation_id', $obligation)->count());
    }

    public function test_a_member_without_the_finance_grant_cannot_collect_at_the_desk(): void
    {
        $context = $this->context();
        $appointment = $this->book($context);
        $obligation = $this->obligationFor($appointment);

        $this->actingAsMember($context, ['operations']);

        $this->postJson($this->payPath($context, $obligation), ['amount_minor' => 25000, 'method' => 'cash'], ['Idempotency-Key' => 'no-finance-'.$appointment])
            ->assertForbidden();

        $this->assertSame('unpaid', (string) DB::table('payment_obligations')->where('id', $obligation)->value('state'));
        $this->assertSame(0, DB::table('payment_transactions')->where('obligation_id', $obligation)->count());
    }

    public function test_the_desk_takes_part_of_the_amount_with_its_own_method(): void
    {
        $context = $this->context();
        $appointment = $this->book($context);
        $obligation = $this->obligationFor($appointment);

        $this->actingAsMember($context, ['operations', 'finance']);

        // A part of what is owed, on a card, with the note the desk typed.
        $this->postJson($this->payPath($context, $obligation), [
            'amount_minor' => 10000,
            'method' => 'card',
            'reason' => 'دفع جزء بالكارد',
        ], ['Idempotency-Key' => 'part-'.$appointment])
            ->assertCreated()
            ->assertJsonPath('state', 'partially_paid');

        $transaction = DB::table('payment_transactions')
            ->where('obligation_id', $obligation)
            ->where('type', 'payment')
            ->first();

        $this->assertNotNull($transaction);
        $this->assertSame(10000, (int) $transaction->amount_minor);
        $this->assertSame('card', (string) $transaction->method);
        $this->assertNotNull($transaction->actor_user_id);

        // And the trail says who took it, how much and how - written by the service, so
        // the API, the desk and anything built on them leave the same row.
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

        $this->postJson($this->payPath($context, $obligation), ['amount_minor' => 30000, 'method' => 'cash'], ['Idempotency-Key' => 'over-'.$appointment])
            ->assertStatus(409)
            ->assertJsonPath('reason', 'payment_exceeds_outstanding');

        $this->assertSame(0, DB::table('payment_transactions')->where('obligation_id', $obligation)->count());
        $this->assertSame('unpaid', (string) DB::table('payment_obligations')->where('id', $obligation)->value('state'));
    }

    public function test_the_receipt_is_read_from_the_ledger_and_prints_what_was_collected(): void
    {
        $context = $this->context();
        $appointment = $this->book($context);
        $obligation = $this->obligationFor($appointment);

        $this->actingAsMember($context, ['operations', 'finance']);

        $this->postJson($this->payPath($context, $obligation), ['amount_minor' => 10000, 'method' => 'card'], ['Idempotency-Key' => 'receipt-'.$appointment])
            ->assertCreated();

        $response = $this->get('/app/'.$context['provider'].'/appointments/'.$appointment.'/receipt');

        $response->assertOk();
        $response->assertSee(__('app.receipt.title'));
        // The amount taken, as the ledger has it - and never a figure nobody collected.
        $response->assertSee('100.00');
        $response->assertSee(__('app.receipt.types.payment'));
    }

    /**
     * @param  array<string, string>  $context
     */
    private function payPath(array $context, string $obligationId): string
    {
        return '/api/v1/providers/'.$context['provider'].'/obligations/'.$obligationId.'/payments';
    }

    private function actingAsMember(array $context, array $capabilities): void
    {
        // A test that signs the desk in twice asks for the same row twice: the second ask
        // is the row the first one made, not a duplicate the database would refuse.
        $membership = DB::table('provider_memberships')
            ->where('provider_id', $context['provider'])
            ->where('user_id', $context['member'])
            ->value('id');

        if (! is_string($membership)) {
            $membership = $this->makeMembership($context['provider'], $context['member']);
        }

        foreach ($capabilities as $capability) {
            $granted = DB::table('provider_capability_assignments')
                ->where('provider_id', $context['provider'])
                ->where('membership_id', $membership)
                ->where('capability', $capability)
                ->exists();

            if (! $granted) {
                $this->makeCapabilityGrant($context['provider'], $membership, $capability);
            }
        }

        // The API routes read the bearer token; the desk screen reads the web guard.
        // The token goes first because authenticate() forgets the resolved guards.
        $this->authenticate($context['member']);
        $this->actingAs(User::query()->findOrFail($context['member']));
    }

    private function actingAsDoctor(array $context): void
    {
        $userId = (string) DB::table('doctor_profiles')->where('id', $context['doctor'])->value('user_id');

        // A doctor at a centre is on its staff list: the provider surface is the staff's,
        // and the doctor's own decisions are made through it. The membership carries no
        // capability, so it grants nothing the desk holds.
        if (! DB::table('provider_memberships')->where('provider_id', $context['provider'])->where('user_id', $userId)->exists()) {
            $this->makeMembership($context['provider'], $userId);
        }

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

    public function test_a_member_without_the_money_grants_cannot_open_the_receipt(): void
    {
        $context = $this->context();
        $appointment = $this->book($context);

        $this->actingAsMember($context, ['operations']);

        $this->get('/app/'.$context['provider'].'/appointments/'.$appointment.'/receipt')->assertForbidden();
    }
}
