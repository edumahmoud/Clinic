<?php

declare(strict_types=1);

namespace App\Payments;

use App\Booking\AppointmentHistory;
use App\Booking\CapacityRelease;
use App\Payments\Gateway\GatewayEvent;
use App\Payments\Gateway\PaymentGateway;
use App\Payments\Gateway\PaymentIntent;
use App\Payments\Gateway\WebhookRejected;
use App\Support\PublicUrl;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Online collection: start a payment at the provider, then believe only its signed word.
 *
 * The obligation is the source of truth for what is owed, and the ledger is the source
 * of truth for what was taken. A callback never writes to either directly: it is verified,
 * matched to the intent it belongs to, checked against the intent's amount and currency,
 * and only then recorded through ObligationService, which recomputes the obligation state
 * from the ledger.
 *
 * Two separate keys make a repeated callback harmless: the provider's own event id is
 * unique in `online_payment_webhook_events`, and the same id is the ledger's idempotency
 * key, so even a callback that arrives twice through two paths records one payment.
 */
final class OnlinePayments
{
    /**
     * How long a started checkout stays the one a second click gets back.
     *
     * Past this the link is presumed dead at the provider and a fresh intent replaces it.
     */
    private const CHECKOUT_WINDOW_MINUTES = 30;

    public function __construct(
        private readonly PaymentGateway $gateway,
        private readonly ObligationService $obligations,
    ) {}

    /**
     * Ask the gateway to collect what is still owed on one obligation.
     *
     * @return array<string, mixed>
     */
    public function start(string $providerId, string $obligationId, string $actorUserId): array
    {
        $obligation = $this->obligation($providerId, $obligationId);

        $state = (string) $obligation['state'];

        if (! in_array($state, ['unpaid', 'partially_paid'], true)) {
            throw new OnlinePaymentRefused('obligation_not_payable');
        }

        $outstanding = (int) $obligation['amount_minor'] - $this->obligations->netPaidFor($obligationId);

        if ($outstanding <= 0) {
            throw new OnlinePaymentRefused('nothing_outstanding');
        }

        $currency = (string) $obligation['currency'];

        // One open checkout per obligation. A second click while a checkout is still live
        // gets that same checkout back instead of a second payable intent for the same
        // money; an intent whose amount no longer matches what is owed (or one older than
        // the checkout window) is expired first, so it can never settle next to the new
        // one and be recorded as a second payment on the same obligation.
        $open = DB::table('online_payment_intents')
            ->where('provider_id', $providerId)
            ->where('obligation_id', $obligationId)
            ->where('status', 'started')
            ->orderByDesc('created_at')
            ->get();

        foreach ($open as $existing) {
            /** @var array<string, mixed> $openRow */
            $openRow = (array) $existing;

            $stillCurrent = (int) $openRow['amount_minor'] === $outstanding
                && (string) $openRow['currency'] === $currency
                && (string) $openRow['gateway'] === $this->gateway->name()
                && $openRow['checkout_url'] !== null
                && CarbonImmutable::parse((string) $openRow['created_at'], 'UTC')
                    ->greaterThan(now()->subMinutes(self::CHECKOUT_WINDOW_MINUTES));

            if ($stillCurrent) {
                return [
                    'intent_id' => (string) $openRow['id'],
                    'gateway' => (string) $openRow['gateway'],
                    'reference' => (string) $openRow['reference'],
                    'checkout_url' => (string) $openRow['checkout_url'],
                    'amount_minor' => (int) $openRow['amount_minor'],
                    'currency' => (string) $openRow['currency'],
                    'reused' => true,
                ];
            }
        }

        if ($open->isNotEmpty()) {
            DB::table('online_payment_intents')
                ->whereIn('id', $open->map(fn (object $row): string => (string) ((array) $row)['id'])->all())
                ->update(['status' => 'expired', 'updated_at' => now()]);
        }

        $intentId = (string) Str::uuid();
        $reference = (string) Str::uuid();

        DB::table('online_payment_intents')->insert([
            'id' => $intentId,
            'provider_id' => $providerId,
            'obligation_id' => $obligationId,
            'gateway' => $this->gateway->name(),
            'reference' => $reference,
            'status' => 'started',
            'amount_minor' => $outstanding,
            'currency' => $currency,
            'created_by_user_id' => $actorUserId,
            'created_at' => now(),
        ]);

        $contact = $this->patientContact($providerId, (string) $obligation['appointment_id']);

        try {
            $checkout = $this->gateway->start(new PaymentIntent(
                reference: $reference,
                amountMinor: $outstanding,
                currency: $currency,
                description: 'Clinic visit '.$obligationId,
                notificationUrl: PublicUrl::to('/api/v1/payments/webhook/'.$this->gateway->name()),
                redirectionUrl: PublicUrl::to('/api/v1/me/appointments/'.$obligation['appointment_id'].'/obligation'),
                patientFirstName: $contact['first_name'],
                patientLastName: $contact['last_name'],
                patientPhone: $contact['phone'],
                patientEmail: $contact['email'],
            ));
        } catch (Throwable $failure) {
            DB::table('online_payment_intents')
                ->where('id', $intentId)
                ->update(['status' => 'failed', 'updated_at' => now()]);

            throw new OnlinePaymentRefused('gateway_refused: '.$failure->getMessage(), 502);
        }

        DB::table('online_payment_intents')
            ->where('id', $intentId)
            ->update([
                'external_reference' => $checkout->externalReference,
                'checkout_url' => $checkout->checkoutUrl,
                'updated_at' => now(),
            ]);

        return [
            'intent_id' => $intentId,
            'gateway' => $this->gateway->name(),
            'reference' => $reference,
            'checkout_url' => $checkout->checkoutUrl,
            'amount_minor' => $outstanding,
            'currency' => $currency,
            'reused' => false,
        ];
    }

    /**
     * Handle one callback from the gateway.
     *
     * @return array<string, mixed>
     *
     * @throws WebhookRejected when the callback cannot be trusted
     */
    public function settle(string $gatewayName, Request $request): array
    {
        if ($gatewayName !== $this->gateway->name()) {
            throw new OnlinePaymentRefused('unknown_gateway', 404);
        }

        $event = $this->gateway->parseWebhook($request);
        $eventRowId = (string) Str::uuid();

        // The provider's event id and its kind are the idempotency key of the whole path:
        // a payment and a refund can share an id, and a redelivery of either must change
        // nothing. The row and the work that follows are one transaction, so a crash in
        // the middle leaves a row that says it has not been applied rather than one that
        // claims it was.
        $inserted = DB::table('online_payment_webhook_events')->insertOrIgnore([
            'id' => $eventRowId,
            'gateway' => $gatewayName,
            'event_id' => $event->eventId,
            'kind' => $event->kind,
            'status' => 'received',
            'amount_minor' => $event->amountMinor,
            'currency' => $event->currency === '' ? null : $event->currency,
            'payload' => json_encode($event->raw, JSON_THROW_ON_ERROR),
            'received_at' => now(),
        ]);

        if ($inserted === 0) {
            // Seen before. If it was applied, this is a redelivery and nothing happens. If
            // it is still `received`, the first attempt died before finishing, so this
            // delivery is the retry the provider is giving us.
            $existing = DB::table('online_payment_webhook_events')
                ->where('gateway', $gatewayName)
                ->where('event_id', $event->eventId)
                ->where('kind', $event->kind)
                ->first();

            /** @var array<string, mixed> $row */
            $row = $existing === null ? [] : (array) $existing;

            if (($row['status'] ?? '') !== 'received') {
                return ['status' => 'duplicate', 'event_id' => $event->eventId, 'kind' => $event->kind];
            }

            $eventRowId = (string) $row['id'];
        }

        return DB::transaction(fn (): array => $this->applyEvent($event, $eventRowId));
    }

    /**
     * Apply one verified event to the intent, the appointment and the ledger.
     *
     * @return array<string, mixed>
     */
    private function applyEvent(GatewayEvent $event, string $eventRowId): array
    {
        $intent = $this->intentFor($event);

        if ($intent === null) {
            $this->markEvent($eventRowId, 'unmatched', null, null, 'intent_not_found');

            return ['status' => 'unmatched', 'event_id' => $event->eventId];
        }

        $providerId = (string) $intent['provider_id'];
        $obligationId = (string) $intent['obligation_id'];

        $this->markEvent($eventRowId, 'received', $providerId, (string) $intent['id'], null);

        // A callback that names a different amount or currency than the intent is not
        // ours to apply: it is recorded and refused, and the obligation does not move.
        if ($event->amountMinor !== (int) $intent['amount_minor']
            || ($event->currency !== '' && $event->currency !== (string) $intent['currency'])) {
            DB::table('online_payment_intents')
                ->where('id', (string) $intent['id'])
                ->update(['status' => 'failed', 'updated_at' => now()]);

            $this->markEvent($eventRowId, 'rejected', $providerId, (string) $intent['id'], 'amount_or_currency_mismatch');

            return ['status' => 'rejected', 'reason' => 'amount_or_currency_mismatch'];
        }

        return match ($event->kind) {
            GatewayEvent::PAYMENT_SUCCEEDED => $this->applyPayment($providerId, $obligationId, $intent, $event, $eventRowId),
            GatewayEvent::REFUND_SUCCEEDED => $this->applyRefund($providerId, $obligationId, $intent, $event, $eventRowId),
            default => $this->applyFailure($intent, $event, $eventRowId),
        };
    }

    /**
     * Give money back through the gateway, then record the refund in the ledger.
     *
     * The ledger entry is written only when the gateway accepted the refund, and the
     * obligation state is recomputed from the ledger, never set from here.
     *
     * @return array<string, mixed>
     */
    public function refund(
        string $providerId,
        string $obligationId,
        int $amountMinor,
        string $actorUserId,
        string $idempotencyKey,
    ): array {
        if ($amountMinor <= 0) {
            throw new OnlinePaymentRefused('amount_must_be_positive', 422);
        }

        $this->obligation($providerId, $obligationId);

        // Nothing leaves the building until the ledger agrees there is something to send
        // back and this key has not been spent.
        $precheck = $this->obligations->refundPrecheck($providerId, $obligationId, $amountMinor, $idempotencyKey);

        if ($precheck !== null) {
            if ($precheck->replayed) {
                return [
                    'state' => $precheck->state,
                    'obligation_id' => $obligationId,
                    'amount_minor' => $amountMinor,
                    'gateway' => $this->gateway->name(),
                    'replayed' => true,
                ];
            }

            throw new OnlinePaymentRefused((string) $precheck->reason);
        }

        $intent = DB::table('online_payment_intents')
            ->where('provider_id', $providerId)
            ->where('obligation_id', $obligationId)
            ->where('status', 'succeeded')
            ->whereNotNull('external_transaction_id')
            ->orderByDesc('settled_at')
            ->first();

        if ($intent === null) {
            throw new OnlinePaymentRefused('no_settled_online_payment');
        }

        /** @var array<string, mixed> $row */
        $row = (array) $intent;

        $accepted = $this->gateway->refund(
            (string) $row['external_transaction_id'],
            $amountMinor,
            (string) $row['currency'],
        );

        if ($accepted === false) {
            throw new OnlinePaymentRefused('gateway_refund_refused', 502);
        }

        $outcome = $this->obligations->record(
            $providerId,
            $obligationId,
            ObligationService::REFUND,
            $amountMinor,
            $this->gateway->name(),
            $actorUserId,
            $idempotencyKey,
            'gateway_refund',
        );

        if (! $outcome->isSuccess()) {
            throw new OnlinePaymentRefused((string) $outcome->reason);
        }

        return [
            'state' => $outcome->state,
            'obligation_id' => $obligationId,
            'amount_minor' => $amountMinor,
            'gateway' => $this->gateway->name(),
        ];
    }

    /**
     * @param  array<string, mixed>  $intent
     * @return array<string, mixed>
     */
    private function applyPayment(string $providerId, string $obligationId, array $intent, GatewayEvent $event, string $eventRowId): array
    {
        // The money and the appointment move together or not at all: a ledger entry that
        // does not confirm the visit is a patient who paid for a slot the sweep will
        // take away from them.
        return DB::transaction(function () use ($providerId, $obligationId, $intent, $event, $eventRowId): array {
            $outcome = $this->obligations->record(
                $providerId,
                $obligationId,
                ObligationService::PAYMENT,
                $event->amountMinor,
                $this->gateway->name(),
                null,
                'psp:'.$event->eventId.':'.$event->kind,
                'gateway_settled',
            );

            if (! $outcome->isSuccess()) {
                $this->markEvent($eventRowId, 'rejected', $providerId, (string) $intent['id'], (string) $outcome->reason);

                return ['status' => 'rejected', 'reason' => (string) $outcome->reason];
            }

            $appointmentId = (string) DB::table('payment_obligations')
                ->where('id', $obligationId)
                ->value('appointment_id');

            $confirmed = $this->confirmPaidAppointment($providerId, $appointmentId, (string) $intent['id']);

            DB::table('online_payment_intents')
                ->where('id', (string) $intent['id'])
                ->update([
                    'status' => 'succeeded',
                    'external_transaction_id' => $event->transactionId,
                    'settled_at' => now(),
                    'updated_at' => now(),
                    // Paid, but the visit could not be confirmed: a human has to give the
                    // money back. The payment is never dropped on the floor.
                    'review_required_reason' => $confirmed ? null : 'paid_after_hold_lost',
                ]);

            $this->markEvent($eventRowId, 'applied', $providerId, (string) $intent['id'], $confirmed ? null : 'paid_after_hold_lost');

            return [
                'status' => 'applied',
                'state' => $outcome->state,
                'replayed' => $outcome->replayed,
                'appointment_confirmed' => $confirmed,
            ];
        });
    }

    /**
     * Turn a paid booking into a confirmed one, under the row locks the rest of the
     * booking path uses.
     *
     * Returns false when the hold is gone, which means the money arrived too late: the
     * caller records that on the intent instead of resurrecting a slot that has already
     * been given to someone else.
     */
    private function confirmPaidAppointment(string $providerId, string $appointmentId, string $correlationId): bool
    {
        $appointment = DB::table('appointments')
            ->where('provider_id', $providerId)
            ->where('id', $appointmentId)
            ->lockForUpdate()
            ->first();

        if ($appointment === null) {
            return false;
        }

        /** @var array<string, mixed> $row */
        $row = (array) $appointment;

        if ((string) $row['status'] !== 'awaiting_payment') {
            // Already confirmed (a second callback, or a staff member got there first):
            // the visit is not lost, so there is nothing to review.
            return (string) $row['status'] === 'confirmed';
        }

        $reservation = DB::table('appointment_reservations')
            ->where('provider_id', $providerId)
            ->where('appointment_id', $appointmentId)
            ->whereIn('state', CapacityRelease::HOLDING_STATES)
            ->lockForUpdate()
            ->first();

        if ($reservation === null) {
            return false;
        }

        /** @var array<string, mixed> $held */
        $held = (array) $reservation;

        if ($held['expires_at'] !== null && now()->greaterThan($held['expires_at'])) {
            return false;
        }

        $now = now();

        DB::table('appointment_reservations')
            ->where('provider_id', $providerId)
            ->where('id', (string) $held['id'])
            ->update(['state' => 'confirmed', 'expires_at' => null, 'updated_at' => $now]);

        DB::table('appointments')
            ->where('provider_id', $providerId)
            ->where('id', $appointmentId)
            ->update(['status' => 'confirmed', 'updated_at' => $now]);

        AppointmentHistory::record(
            $providerId,
            $appointmentId,
            'awaiting_payment',
            'confirmed',
            null,
            AppointmentHistory::SYSTEM,
            'payment_confirmed',
            $correlationId,
        );

        return true;
    }

    /**
     * @param  array<string, mixed>  $intent
     * @return array<string, mixed>
     */
    private function applyRefund(string $providerId, string $obligationId, array $intent, GatewayEvent $event, string $eventRowId): array
    {
        $outcome = $this->obligations->record(
            $providerId,
            $obligationId,
            ObligationService::REFUND,
            $event->amountMinor,
            $this->gateway->name(),
            null,
            'psp:'.$event->eventId.':'.$event->kind,
            'gateway_refund',
        );

        if (! $outcome->isSuccess()) {
            $this->markEvent($eventRowId, 'rejected', $providerId, (string) $intent['id'], (string) $outcome->reason);

            return ['status' => 'rejected', 'reason' => (string) $outcome->reason];
        }

        $this->markEvent($eventRowId, 'applied', $providerId, (string) $intent['id'], null);

        return ['status' => 'applied', 'state' => $outcome->state, 'replayed' => $outcome->replayed];
    }

    /**
     * @param  array<string, mixed>  $intent
     * @return array<string, mixed>
     */
    private function applyFailure(array $intent, GatewayEvent $event, string $eventRowId): array
    {
        DB::table('online_payment_intents')
            ->where('id', (string) $intent['id'])
            ->update(['status' => 'failed', 'updated_at' => now()]);

        $this->markEvent($eventRowId, 'applied', (string) $intent['provider_id'], (string) $intent['id'], 'payment_failed');

        return ['status' => 'applied', 'state' => 'failed'];
    }

    /**
     * @return array<string, mixed>
     */
    private function obligation(string $providerId, string $obligationId): array
    {
        $obligation = DB::table('payment_obligations')
            ->where('provider_id', $providerId)
            ->where('id', $obligationId)
            ->first();

        if ($obligation === null) {
            throw new OnlinePaymentRefused('obligation_not_found', 404);
        }

        /** @var array<string, mixed> $row */
        $row = (array) $obligation;

        return $row;
    }

    /**
     * The intent a callback belongs to: ours by reference, the provider's by order id.
     *
     * @return array<string, mixed>|null
     */
    private function intentFor(GatewayEvent $event): ?array
    {
        $query = DB::table('online_payment_intents');

        if ($event->reference !== null) {
            $intent = (clone $query)->where('reference', $event->reference)->first();
        } elseif ($event->externalReference !== null) {
            $intent = $query->where('external_reference', $event->externalReference)->first();
        } else {
            return null;
        }

        if ($intent === null) {
            return null;
        }

        /** @var array<string, mixed> $row */
        $row = (array) $intent;

        return $row;
    }

    private function markEvent(string $id, string $status, ?string $providerId, ?string $intentId, ?string $reason): void
    {
        DB::table('online_payment_webhook_events')
            ->where('id', $id)
            ->update([
                'status' => $status,
                'provider_id' => $providerId,
                'intent_id' => $intentId,
                'reason' => $reason,
            ]);
    }

    /**
     * @return array{first_name: string, last_name: string, phone: ?string, email: ?string}
     */
    private function patientContact(string $providerId, string $appointmentId): array
    {
        $row = DB::table('appointments as appointments')
            ->join('patients as patients', 'patients.id', '=', 'appointments.patient_id')
            ->leftJoin('users as users', 'users.id', '=', 'patients.user_id')
            ->where('appointments.provider_id', $providerId)
            ->where('appointments.id', $appointmentId)
            ->first(['users.name', 'users.phone', 'users.email']);

        /** @var array<string, mixed> $contact */
        $contact = $row === null ? [] : (array) $row;

        $name = isset($contact['name']) && is_string($contact['name']) ? $contact['name'] : '';
        $parts = $name === '' ? [] : explode(' ', $name, 2);

        return [
            'first_name' => $parts[0] ?? 'Patient',
            'last_name' => $parts[1] ?? '',
            'phone' => isset($contact['phone']) && is_string($contact['phone']) ? $contact['phone'] : null,
            'email' => isset($contact['email']) && is_string($contact['email']) ? $contact['email'] : null,
        ];
    }
}
