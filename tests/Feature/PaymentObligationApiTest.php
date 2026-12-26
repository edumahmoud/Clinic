<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Booking\AppointmentHistory;
use App\Booking\BookingService;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * Money owed and money recorded, over HTTP.
 *
 * There is no gateway in any of this: a payment is a cash fact a staff member
 * records, the obligation's state is derived from the ledger, and a repeated request
 * must never become a second entry.
 */
final class PaymentObligationApiTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_a_booking_creates_an_obligation_from_the_price_snapshot(): void
    {
        $context = $this->context();
        $appointmentId = $this->book($context, $context['slot']);

        $obligation = (array) DB::table('payment_obligations')->where('appointment_id', $appointmentId)->first();

        $this->assertSame(25000, (int) $obligation['amount_minor']);
        $this->assertSame(25000, (int) $obligation['price_minor']);
        $this->assertSame('EGP', $obligation['currency']);
        $this->assertSame('unpaid', $obligation['state']);
    }

    public function test_a_later_price_change_does_not_rewrite_an_existing_obligation(): void
    {
        $context = $this->context();
        $appointmentId = $this->book($context, $context['slot']);

        DB::table('doctor_service_branches')->where('id', $context['offering'])->update(['price_minor' => 40000]);

        $this->assertSame(
            25000,
            (int) DB::table('payment_obligations')->where('appointment_id', $appointmentId)->value('amount_minor')
        );

        $later = $this->book(
            $context,
            $this->makeSlot($context['provider'], $context['branch'], $context['offering'], 1, '2027-08-02 09:00:00')
        );

        $this->assertSame(
            40000,
            (int) DB::table('payment_obligations')->where('appointment_id', $later)->value('amount_minor')
        );
    }

    public function test_a_cash_payment_marks_the_obligation_paid_with_one_ledger_entry(): void
    {
        $context = $this->context();
        $appointmentId = $this->book($context, $context['slot']);
        $obligationId = $this->obligationFor($appointmentId);

        $this->actingAsMember($context);

        $response = $this->postJson(
            '/api/v1/providers/'.$context['provider'].'/obligations/'.$obligationId.'/payments',
            ['amount_minor' => 25000, 'method' => 'cash'],
            ['Idempotency-Key' => 'cash-1']
        );

        $response->assertCreated();
        $response->assertJsonPath('state', 'paid');

        $this->assertSame(1, DB::table('payment_transactions')->where('obligation_id', $obligationId)->count());
        $this->assertSame(
            'paid',
            DB::table('payment_obligations')->where('id', $obligationId)->value('state')
        );
        $this->assertSame(
            1,
            DB::table('payment_obligation_status_history')
                ->where('obligation_id', $obligationId)
                ->where('to_status', 'paid')
                ->count()
        );
    }

    public function test_a_member_holding_only_collection_takes_the_money_end_to_end(): void
    {
        $context = $this->context();
        $appointmentId = $this->book($context, $context['slot']);
        $obligationId = $this->obligationFor($appointmentId);

        // The desk's grant is collection: it reads what is owed, takes the money and hands
        // over the receipt. Refunding, voiding and setting the amount are not its.
        $membershipId = $this->makeMembership($context['provider'], $context['member']);
        $this->makeCapabilityGrant($context['provider'], $membershipId, 'collection');
        $this->authenticate($context['member']);

        $this->getJson('/api/v1/providers/'.$context['provider'].'/appointments/'.$appointmentId.'/obligation')
            ->assertOk();

        $paid = $this->postJson(
            '/api/v1/providers/'.$context['provider'].'/obligations/'.$obligationId.'/payments',
            ['amount_minor' => 25000, 'method' => 'cash'],
            ['Idempotency-Key' => 'collection-only-1']
        );

        $paid->assertCreated()->assertJsonPath('state', 'paid');

        $this->assertSame('paid', (string) DB::table('payment_obligations')->where('id', $obligationId)->value('state'));
        $this->assertSame(1, DB::table('payment_transactions')->where('obligation_id', $obligationId)->count());

        $this->getJson('/api/v1/providers/'.$context['provider'].'/appointments/'.$appointmentId.'/receipt')
            ->assertOk();

        $this->postJson('/api/v1/providers/'.$context['provider'].'/obligations/'.$obligationId.'/refunds', [
            'amount_minor' => 25000,
            'method' => 'cash',
            'reason' => 'wrong amount',
        ], ['Idempotency-Key' => 'collection-only-refund'])->assertForbidden();

        $this->postJson('/api/v1/providers/'.$context['provider'].'/obligations/'.$obligationId.'/void', [
            'reason' => 'no show',
        ])->assertForbidden();
    }

    public function test_a_refund_marks_the_obligation_refunded_with_a_second_entry(): void
    {
        $context = $this->context();
        $appointmentId = $this->book($context, $context['slot']);
        $obligationId = $this->obligationFor($appointmentId);

        $this->actingAsMember($context);

        $this->postJson(
            '/api/v1/providers/'.$context['provider'].'/obligations/'.$obligationId.'/payments',
            ['amount_minor' => 25000, 'method' => 'cash'],
            ['Idempotency-Key' => 'cash-1']
        )->assertCreated();

        $refund = $this->postJson(
            '/api/v1/providers/'.$context['provider'].'/obligations/'.$obligationId.'/refunds',
            ['amount_minor' => 25000, 'method' => 'cash', 'reason' => 'visit cancelled'],
            ['Idempotency-Key' => 'refund-1']
        );

        $refund->assertCreated();
        $refund->assertJsonPath('state', 'refunded');
        $this->assertSame(2, DB::table('payment_transactions')->where('obligation_id', $obligationId)->count());
    }

    public function test_the_same_idempotency_key_does_not_record_two_payments(): void
    {
        $context = $this->context();
        $appointmentId = $this->book($context, $context['slot']);
        $obligationId = $this->obligationFor($appointmentId);

        $this->actingAsMember($context);

        $url = '/api/v1/providers/'.$context['provider'].'/obligations/'.$obligationId.'/payments';
        $payload = ['amount_minor' => 25000, 'method' => 'cash'];

        $this->postJson($url, $payload, ['Idempotency-Key' => 'cash-1'])->assertCreated();
        $second = $this->postJson($url, $payload, ['Idempotency-Key' => 'cash-1']);

        $second->assertOk();
        $second->assertJsonPath('replayed', true);
        $this->assertSame(1, DB::table('payment_transactions')->where('obligation_id', $obligationId)->count());
    }

    public function test_a_patient_cannot_record_a_payment(): void
    {
        $context = $this->context();
        $appointmentId = $this->book($context, $context['slot']);
        $obligationId = $this->obligationFor($appointmentId);

        $this->actingAsPatient($context);

        $this->postJson(
            '/api/v1/providers/'.$context['provider'].'/obligations/'.$obligationId.'/payments',
            ['amount_minor' => 25000, 'method' => 'cash'],
            ['Idempotency-Key' => 'cash-1']
        )->assertForbidden();

        $this->assertSame(0, DB::table('payment_transactions')->count());
    }

    public function test_a_patient_reads_only_their_own_obligation(): void
    {
        $context = $this->context();
        $mine = $this->book($context, $context['slot']);
        $theirs = $this->book(
            $context,
            $this->makeSlot($context['provider'], $context['branch'], $context['offering'], 1, '2027-08-03 09:00:00'),
            $this->makePatient(),
        );

        $this->actingAsPatient($context);

        $this->getJson('/api/v1/me/appointments/'.$mine.'/obligation')
            ->assertOk()
            ->assertJsonPath('obligation.amount_minor', 25000);

        $this->getJson('/api/v1/me/appointments/'.$theirs.'/obligation')->assertNotFound();
    }

    public function test_a_partially_paid_obligation_cannot_be_voided(): void
    {
        $context = $this->context();
        $appointmentId = $this->book($context, $context['slot']);
        $obligationId = $this->obligationFor($appointmentId);

        $this->actingAsMember($context);

        $this->postJson(
            '/api/v1/providers/'.$context['provider'].'/obligations/'.$obligationId.'/payments',
            ['amount_minor' => 10000, 'method' => 'cash'],
            ['Idempotency-Key' => 'part-1']
        )->assertCreated()->assertJsonPath('state', 'partially_paid');

        $this->postJson(
            '/api/v1/providers/'.$context['provider'].'/obligations/'.$obligationId.'/void',
            ['reason' => 'should not work']
        )->assertStatus(409)->assertJsonPath('reason', 'obligation_not_voidable');
    }

    public function test_an_unpaid_obligation_can_be_voided(): void
    {
        $context = $this->context();
        $appointmentId = $this->book($context, $context['slot']);
        $obligationId = $this->obligationFor($appointmentId);

        $this->actingAsMember($context);

        $this->postJson(
            '/api/v1/providers/'.$context['provider'].'/obligations/'.$obligationId.'/void',
            ['reason' => 'duplicate booking']
        )->assertCreated()->assertJsonPath('state', 'void');
    }

    public function test_the_ledger_refuses_updates(): void
    {
        $context = $this->context();
        $appointmentId = $this->book($context, $context['slot']);
        $obligationId = $this->obligationFor($appointmentId);

        $this->actingAsMember($context);

        $this->postJson(
            '/api/v1/providers/'.$context['provider'].'/obligations/'.$obligationId.'/payments',
            ['amount_minor' => 25000, 'method' => 'cash'],
            ['Idempotency-Key' => 'cash-1']
        )->assertCreated();

        $this->assertSame(1, DB::table('payment_transactions')->count());

        $this->expectException(QueryException::class);

        DB::table('payment_transactions')->update(['amount_minor' => 1]);
    }

    public function test_a_reschedule_to_another_offering_reopens_the_obligation_at_the_new_price(): void
    {
        $context = $this->context();
        $appointmentId = $this->book($context, $context['slot']);
        $oldObligation = $this->obligationFor($appointmentId);

        $otherOffering = $this->makeOffering(
            $context['provider'],
            $context['branch'],
            $context['doctor'],
            $this->makeService($context['provider'], 'SECOND'),
        );
        DB::table('doctor_service_branches')->where('id', $otherOffering)->update(['price_minor' => 40000]);
        $otherSlot = $this->makeSlot($context['provider'], $context['branch'], $otherOffering, 1, '2027-08-05 09:00:00');

        $moved = (app(BookingService::class))->reschedule(
            $context['provider'],
            $appointmentId,
            $otherSlot,
            $context['member'],
            'provider',
        );

        $this->assertTrue($moved->isSuccess());

        // The visit is the same visit, now priced at the new offering.
        $this->assertSame($appointmentId, (string) $moved->appointmentId);
        $newAppointment = (array) DB::table('appointments')->where('id', $appointmentId)->first();
        $this->assertSame($otherOffering, $newAppointment['offering_id']);
        $this->assertSame(40000, (int) $newAppointment['price_minor']);

        // The one obligation is repriced to the service the patient is moving to, and
        // the change is written into its history rather than replacing the row.
        $this->assertSame('unpaid', DB::table('payment_obligations')->where('id', $oldObligation)->value('state'));
        $this->assertSame(
            1,
            DB::table('payment_obligation_status_history')
                ->where('obligation_id', $oldObligation)
                ->where('reason', 'superseded_by_reschedule')
                ->count()
        );

        // One obligation per appointment: the same row, repriced.
        $newObligation = (array) DB::table('payment_obligations')
            ->where('appointment_id', (string) $moved->appointmentId)
            ->first();

        $this->assertSame(40000, (int) $newObligation['amount_minor']);
        $this->assertSame('unpaid', $newObligation['state']);
    }

    public function test_a_reschedule_to_another_offering_is_refused_once_money_was_taken(): void
    {
        $context = $this->context();
        $appointmentId = $this->book($context, $context['slot']);
        $obligationId = $this->obligationFor($appointmentId);

        $this->actingAsMember($context);

        $this->postJson(
            '/api/v1/providers/'.$context['provider'].'/obligations/'.$obligationId.'/payments',
            ['amount_minor' => 25000, 'method' => 'cash'],
            ['Idempotency-Key' => 'cash-1']
        )->assertCreated();

        $otherOffering = $this->makeOffering(
            $context['provider'],
            $context['branch'],
            $context['doctor'],
            $this->makeService($context['provider'], 'SECOND'),
        );
        $otherSlot = $this->makeSlot($context['provider'], $context['branch'], $otherOffering, 1, '2027-08-06 09:00:00');

        $refused = (app(BookingService::class))->reschedule(
            $context['provider'],
            $appointmentId,
            $otherSlot,
            $context['member'],
            'provider',
        );

        $this->assertFalse($refused->isSuccess());
        $this->assertSame('obligation_settled', $refused->reason);
        $this->assertSame('confirmed', DB::table('appointments')->where('id', $appointmentId)->value('status'));
    }

    /**
     * @param  array<string, string>  $context
     */
    private function book(array $context, string $slotId, ?string $patientId = null): string
    {
        $result = (app(BookingService::class))->book(
            $context['provider'],
            $slotId,
            $patientId ?? $context['patient'],
            $context['member'],
            (string) Str::uuid(),
            'web',
            AppointmentHistory::PROVIDER,
        );

        return (string) $result->appointmentId;
    }

    private function obligationFor(string $appointmentId): string
    {
        return (string) DB::table('payment_obligations')->where('appointment_id', $appointmentId)->value('id');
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
        $offering = $this->makeOffering($provider, $branch, $doctor, $service);

        return [
            'provider' => $provider,
            'branch' => $branch,
            'doctor' => $doctor,
            'offering' => $offering,
            'slot' => $this->makeSlot($provider, $branch, $offering, 1, '2027-08-01 09:00:00'),
            'patient' => $this->makePatient(),
            'member' => $this->makeUser(),
        ];
    }

    /**
     * @param  array<string, string>  $context
     */
    private function actingAsMember(array $context): void
    {
        $membershipId = $this->makeMembership($context['provider'], $context['member']);
        $this->makeCapabilityGrant($context['provider'], $membershipId, 'finance');
        $this->makeCapabilityGrant($context['provider'], $membershipId, 'operations');
        $this->authenticate($context['member']);
    }

    /**
     * @param  array<string, string>  $context
     */
    private function actingAsPatient(array &$context): void
    {
        $userId = $this->makeUser();
        DB::table('patients')->where('id', $context['patient'])->update(['user_id' => $userId]);
        $this->authenticate($userId);
    }

    private function authenticate(string $userId): void
    {
        $user = User::query()->findOrFail($userId);

        $this->withToken((string) $user->createToken('payment-api-test')->plainTextToken);
    }
}
