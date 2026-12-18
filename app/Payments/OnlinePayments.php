<?php

declare(strict_types=1);

namespace App\Payments;

use App\Payments\Gateway\GatewayEvent;
use App\Payments\Gateway\PaymentGateway;
use App\Payments\Gateway\PaymentIntent;
use App\Payments\Gateway\WebhookRejected;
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

        $intentId = (string) Str::uuid();
        $reference = (string) Str::uuid();
        $currency = (string) $obligation['currency'];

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
                notificationUrl: url('/api/v1/payments/webhook/'.$this->gateway->name()),
                redirectionUrl: url('/api/v1/me/appointments/'.$obligation['appointment_id'].'/obligation'),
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

        // The provider's event id is the idempotency key of the whole path. If it is
        // already here, this is a redelivery and nothing else happens.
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
            return ['status' => 'duplicate', 'event_id' => $event->eventId];
        }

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

        $outcome = match ($event->kind) {
            GatewayEvent::PAYMENT_SUCCEEDED => $this->applyPayment($providerId, $obligationId, $intent, $event, $eventRowId),
            GatewayEvent::REFUND_SUCCEEDED => $this->applyRefund($providerId, $obligationId, $intent, $event, $eventRowId),
            default => $this->applyFailure($intent, $event, $eventRowId),
        };

        return $outcome;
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
        $outcome = $this->obligations->record(
            $providerId,
            $obligationId,
            ObligationService::PAYMENT,
            $event->amountMinor,
            $this->gateway->name(),
            null,
            'psp:'.$event->eventId,
            'gateway_settled',
        );

        if (! $outcome->isSuccess()) {
            $this->markEvent($eventRowId, 'rejected', $providerId, (string) $intent['id'], (string) $outcome->reason);

            return ['status' => 'rejected', 'reason' => (string) $outcome->reason];
        }

        DB::table('online_payment_intents')
            ->where('id', (string) $intent['id'])
            ->update([
                'status' => 'succeeded',
                'external_transaction_id' => $event->transactionId,
                'settled_at' => now(),
                'updated_at' => now(),
            ]);

        $this->markEvent($eventRowId, 'applied', $providerId, (string) $intent['id'], null);

        return ['status' => 'applied', 'state' => $outcome->state, 'replayed' => $outcome->replayed];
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
            'psp:'.$event->eventId,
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
