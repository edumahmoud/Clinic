<?php

declare(strict_types=1);

namespace App\Payments;

use App\Audit\AuditLog;
use App\Booking\DatabaseErrors;
use App\Notifications\Outbox;
use App\Notifications\Recipients;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

/**
 * Money owed, and the ledger of money taken and given back.
 *
 * No gateway is involved: a payment is a cash fact a staff member records, and the
 * obligation's state is derived from the ledger rather than set by hand. Every write
 * runs in one transaction that locks the obligation row first, so two people taking
 * money for the same visit cannot interleave, and a retried request with the same
 * idempotency key returns the first outcome instead of recording a second entry.
 */
final class ObligationService
{
    public const PAYMENT = 'payment';

    /**
     * Settle what a visit costs, on a price nobody had set.
     *
     * Only an obligation that carries no amount can be set this way: once money has been
     * taken against a price, changing it would rewrite what the patient agreed to, and
     * that is a refund decision for a human rather than a correction here.
     */
    public function setAmount(string $providerId, string $obligationId, int $amountMinor, ?string $actorUserId, ?string $reason = null): PaymentOutcome
    {
        if ($amountMinor < 0) {
            throw new InvalidArgumentException('An amount cannot be negative.');
        }

        return DB::transaction(function () use ($providerId, $obligationId, $amountMinor, $actorUserId, $reason): PaymentOutcome {
            $obligation = DB::table('payment_obligations')
                ->where('provider_id', $providerId)
                ->where('id', $obligationId)
                ->lockForUpdate()
                ->first();

            if ($obligation === null) {
                return new PaymentOutcome('conflict', $obligationId, 'obligation_not_found');
            }

            /** @var array<string, mixed> $row */
            $row = (array) $obligation;

            if ((string) $row['state'] === 'void') {
                return new PaymentOutcome('conflict', $obligationId, 'obligation_void');
            }

            if ($row['amount_minor'] !== null) {
                return new PaymentOutcome('conflict', $obligationId, 'amount_already_set');
            }

            $now = now();

            DB::table('payment_obligations')
                ->where('provider_id', $providerId)
                ->where('id', $obligationId)
                ->update([
                    'amount_minor' => $amountMinor,
                    'price_minor' => $amountMinor,
                    'updated_at' => $now,
                ]);

            DB::table('payment_obligation_status_history')->insert([
                'id' => (string) Str::uuid(),
                'provider_id' => $providerId,
                'obligation_id' => $obligationId,
                'from_status' => (string) $row['state'],
                'to_status' => (string) $row['state'],
                'reason' => $reason ?? 'amount_set',
                'actor_user_id' => $actorUserId,
                'actor_role' => 'staff',
                'occurred_at' => $now,
                'correlation_id' => null,
                'created_at' => $now,
            ]);

            return new PaymentOutcome((string) $row['state'], $obligationId);
        });
    }

    public const REFUND = 'refund';

    /**
     * Snapshot what the patient owes, at booking time.
     *
     * The amount and the collection terms are copied from the offering as it was
     * when the appointment was made: a later price change never rewrites history. An
     * offering whose price nobody has set yet produces an obligation with no amount -
     * not a zero, which would say the visit is free.
     */
    public static function createForAppointment(
        string $providerId,
        string $appointmentId,
        ?int $amountMinor,
        string $currency,
        string $collectionPolicy,
        string $paymentMethod,
        string $actorUserId,
        ?string $correlationId = null,
    ): string {
        $id = (string) Str::uuid();
        $now = now();

        DB::table('payment_obligations')->insert([
            'id' => $id,
            'provider_id' => $providerId,
            'appointment_id' => $appointmentId,
            'amount_minor' => $amountMinor,
            'currency' => $currency,
            'collection_policy' => $collectionPolicy,
            'payment_method' => $paymentMethod,
            'price_minor' => $amountMinor,
            'state' => 'unpaid',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table('payment_obligation_status_history')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $providerId,
            'obligation_id' => $id,
            'from_status' => null,
            'to_status' => 'unpaid',
            'reason' => 'created_with_appointment',
            'actor_user_id' => $actorUserId,
            'actor_role' => 'system',
            'occurred_at' => $now,
            'correlation_id' => $correlationId,
            'created_at' => $now,
        ]);

        return $id;
    }

    public function record(
        string $providerId,
        string $obligationId,
        string $type,
        int $amountMinor,
        string $method,
        ?string $actorUserId,
        string $idempotencyKey,
        ?string $reason = null,
    ): PaymentOutcome {
        if (! in_array($type, [self::PAYMENT, self::REFUND], true)) {
            throw new InvalidArgumentException('Unknown ledger entry type: '.$type);
        }

        if ($amountMinor <= 0) {
            throw new InvalidArgumentException('A ledger entry must be a positive amount in minor units.');
        }

        $keyHash = hash('sha256', $idempotencyKey);

        try {
            return DB::transaction(function () use (
                $providerId,
                $obligationId,
                $type,
                $amountMinor,
                $method,
                $actorUserId,
                $keyHash,
                $reason
            ): PaymentOutcome {
                $obligation = DB::table('payment_obligations')
                    ->where('provider_id', $providerId)
                    ->where('id', $obligationId)
                    ->lockForUpdate()
                    ->first();

                if ($obligation === null) {
                    return new PaymentOutcome('conflict', $obligationId, 'obligation_not_found');
                }

                /** @var array<string, mixed> $row */
                $row = (array) $obligation;
                $state = (string) $row['state'];

                if ($state === 'void') {
                    return new PaymentOutcome('conflict', $obligationId, 'obligation_void');
                }

                // A retried request returns the first outcome, never a second entry.
                $existing = DB::table('payment_transactions')
                    ->where('obligation_id', $obligationId)
                    ->where('idempotency_key_hash', $keyHash)
                    ->exists();

                if ($existing) {
                    return new PaymentOutcome($state, $obligationId, null, true);
                }

                if ($type === self::REFUND) {
                    $net = $this->netPaid($obligationId);

                    if ($amountMinor > $net) {
                        return new PaymentOutcome('conflict', $obligationId, 'refund_exceeds_paid');
                    }
                }

                // A payment is capped at what is still owed. Taking more than the visit
                // costs is not a bigger payment, it is a mistake, and the ledger should say
                // so rather than report the obligation paid with a surplus inside it.
                if ($type === self::PAYMENT) {
                    // No amount yet: the desk sets what the visit costs before taking
                    // money for it, so there is nothing to pay against until then.
                    if ($row['amount_minor'] === null) {
                        return new PaymentOutcome('conflict', $obligationId, 'price_undetermined');
                    }

                    $outstanding = (int) $row['amount_minor'] - $this->netPaid($obligationId);

                    if ($amountMinor > $outstanding) {
                        return new PaymentOutcome('conflict', $obligationId, 'payment_exceeds_outstanding');
                    }
                }

                $now = now();

                DB::table('payment_transactions')->insert([
                    'id' => (string) Str::uuid(),
                    'provider_id' => $providerId,
                    'obligation_id' => $obligationId,
                    'type' => $type,
                    'amount_minor' => $amountMinor,
                    'currency' => (string) $row['currency'],
                    'method' => $method,
                    'idempotency_key_hash' => $keyHash,
                    'actor_user_id' => $actorUserId,
                    'reason' => $reason,
                    'occurred_at' => $now,
                    'created_at' => $now,
                ]);

                $hasRefund = DB::table('payment_transactions')
                    ->where('obligation_id', $obligationId)
                    ->where('type', self::REFUND)
                    ->exists();

                $next = $this->stateFrom((int) $row['amount_minor'], $this->netPaid($obligationId), $hasRefund);

                if ($next !== $state) {
                    DB::table('payment_obligations')
                        ->where('provider_id', $providerId)
                        ->where('id', $obligationId)
                        ->update(['state' => $next, 'updated_at' => $now]);

                    $this->history($providerId, $obligationId, $state, $next, $actorUserId, $reason, $keyHash);
                }

                // Who took what, when and how: the ledger says the money moved, this
                // says the person who moved it. It is written here rather than in a
                // controller so every path that takes money leaves the same trail -
                // the API, the desk, and anything built on top of them later.
                $branchId = DB::table('appointments')
                    ->where('provider_id', $providerId)
                    ->where('id', (string) $row['appointment_id'])
                    ->value('branch_id');

                (new AuditLog)->record(
                    $providerId,
                    $actorUserId,
                    null,
                    $type === self::PAYMENT ? 'payment.collected' : 'payment.refunded',
                    'payment_obligation',
                    $obligationId,
                    ['state' => $state],
                    [
                        'appointment_id' => (string) $row['appointment_id'],
                        'amount_minor' => $amountMinor,
                        'currency' => (string) $row['currency'],
                        'method' => $method,
                        'reason' => $reason,
                        'state' => $next,
                    ],
                    $branchId === null ? null : (string) $branchId,
                );

                $this->notifyLedgerEntry($providerId, $row, $type, $amountMinor, $next);

                return new PaymentOutcome($next, $obligationId);
            });
        } catch (Throwable $exception) {
            if ($this->isDuplicateKey($exception)) {
                // Two requests with the same key raced; the other one committed.
                $state = (string) DB::table('payment_obligations')
                    ->where('provider_id', $providerId)
                    ->where('id', $obligationId)
                    ->value('state');

                return new PaymentOutcome($state === '' ? 'unpaid' : $state, $obligationId, null, true);
            }

            throw $exception;
        }
    }

    /**
     * A payment or a refund is news to the patient: it changes what they owe.
     *
     * @param  array<string, mixed>  $obligation
     */
    private function notifyLedgerEntry(string $providerId, array $obligation, string $type, int $amountMinor, string $state): void
    {
        $appointmentId = $obligation['appointment_id'] ?? null;

        if (! is_string($appointmentId)) {
            return;
        }

        $visit = DB::table('appointments as a')
            ->leftJoin('patients as pt', 'pt.id', '=', 'a.patient_id')
            ->where('a.id', $appointmentId)
            ->first(['a.patient_id', 'pt.display_name as patient_name']);

        if ($visit === null || $visit->patient_id === null) {
            return;
        }

        $patientId = (string) $visit->patient_id;

        Outbox::record(
            $type === self::REFUND ? Outbox::PAYMENT_REFUNDED : Outbox::PAYMENT_RECORDED,
            'obligation',
            (string) ($obligation['id'] ?? ''),
            [
                'appointment_id' => $appointmentId,
                'obligation_id' => $obligation['id'] ?? null,
                'amount_minor' => $amountMinor,
                'currency' => $obligation['currency'] ?? null,
                'state' => $state,
                'patient_name' => $visit->patient_name,
            ],
            [Recipients::patientUser((string) $patientId)],
            $providerId,
        );
    }

    public function void(
        string $providerId,
        string $obligationId,
        string $actorUserId,
        string $reason,
    ): PaymentOutcome {
        return DB::transaction(function () use ($providerId, $obligationId, $actorUserId, $reason): PaymentOutcome {
            $obligation = DB::table('payment_obligations')
                ->where('provider_id', $providerId)
                ->where('id', $obligationId)
                ->lockForUpdate()
                ->first();

            if ($obligation === null) {
                return new PaymentOutcome('conflict', $obligationId, 'obligation_not_found');
            }

            /** @var array<string, mixed> $row */
            $row = (array) $obligation;
            $state = (string) $row['state'];

            if ($state === 'void') {
                return new PaymentOutcome('void', $obligationId, null, true);
            }

            // Money already taken has to be refunded first; voiding it would
            // leave the ledger and the obligation disagreeing.
            if ($state !== 'unpaid') {
                return new PaymentOutcome('conflict', $obligationId, 'obligation_not_voidable');
            }

            $now = now();

            DB::table('payment_obligations')
                ->where('provider_id', $providerId)
                ->where('id', $obligationId)
                ->update(['state' => 'void', 'updated_at' => $now]);

            $this->history($providerId, $obligationId, $state, 'void', $actorUserId, $reason, null);

            $branchId = DB::table('appointments')
                ->where('provider_id', $providerId)
                ->where('id', (string) $row['appointment_id'])
                ->value('branch_id');

            (new AuditLog)->record(
                $providerId,
                $actorUserId,
                null,
                'payment.voided',
                'payment_obligation',
                $obligationId,
                ['state' => $state],
                ['reason' => $reason, 'state' => 'void'],
                $branchId === null ? null : (string) $branchId,
            );

            return new PaymentOutcome('void', $obligationId);
        });
    }

    /**
     * Ask the ledger whether a refund may go ahead, before a gateway is told anything.
     *
     * A refund leaves our building: the money is gone the moment the provider accepts it,
     * and a ledger check afterwards can only report the mistake. So the same questions the
     * ledger will ask - is this key already spent, and is there anything left to give back
     * - are asked first, under the obligation's own row lock.
     *
     * Returns null when the refund may proceed.
     */
    public function refundPrecheck(
        string $providerId,
        string $obligationId,
        int $amountMinor,
        string $idempotencyKey,
    ): ?PaymentOutcome {
        $keyHash = hash('sha256', $idempotencyKey);

        return DB::transaction(function () use ($providerId, $obligationId, $amountMinor, $keyHash): ?PaymentOutcome {
            $obligation = DB::table('payment_obligations')
                ->where('provider_id', $providerId)
                ->where('id', $obligationId)
                ->lockForUpdate()
                ->first();

            if ($obligation === null) {
                return new PaymentOutcome('conflict', $obligationId, 'obligation_not_found');
            }

            /** @var array<string, mixed> $row */
            $row = (array) $obligation;

            if ((string) $row['state'] === 'void') {
                return new PaymentOutcome('conflict', $obligationId, 'obligation_void');
            }

            // A retried request is answered from the ledger, not from the provider: this is
            // the check that stops a second refund leaving the building.
            $existing = DB::table('payment_transactions')
                ->where('obligation_id', $obligationId)
                ->where('idempotency_key_hash', $keyHash)
                ->exists();

            if ($existing) {
                return new PaymentOutcome((string) $row['state'], $obligationId, null, true);
            }

            if ($amountMinor > $this->netPaid($obligationId)) {
                return new PaymentOutcome('conflict', $obligationId, 'refund_exceeds_paid');
            }

            return null;
        });
    }

    /**
     * What has actually been paid against one obligation, net of refunds.
     *
     * Public because an online payment has to ask the same question before it names an
     * amount: the ledger is the only place that knows.
     */
    public function netPaidFor(string $obligationId): int
    {
        return $this->netPaid($obligationId);
    }

    /**
     * What is still owed on one obligation, in minor units.
     *
     * The amount snapshotted at booking minus what the ledger holds: the same
     * arithmetic the payment cap uses, exposed so the desk can ask before it takes
     * money and so the visit gate and the collection button agree.
     */
    public function outstanding(string $providerId, string $obligationId): int
    {
        $amount = DB::table('payment_obligations')
            ->where('provider_id', $providerId)
            ->where('id', $obligationId)
            ->value('amount_minor');

        if ($amount === null) {
            return 0;
        }

        return max(0, (int) $amount - $this->netPaid($obligationId));
    }

    private function netPaid(string $obligationId): int
    {
        $payments = (int) DB::table('payment_transactions')
            ->where('obligation_id', $obligationId)
            ->where('type', self::PAYMENT)
            ->sum('amount_minor');

        $refunds = (int) DB::table('payment_transactions')
            ->where('obligation_id', $obligationId)
            ->where('type', self::REFUND)
            ->sum('amount_minor');

        return $payments - $refunds;
    }

    /**
     * The obligation state the ledger implies. Money is derived, never set by hand.
     */
    private function stateFrom(int $amountMinor, int $netPaid, bool $hasRefund): string
    {
        if ($netPaid <= 0) {
            return $hasRefund ? 'refunded' : 'unpaid';
        }

        return $netPaid >= $amountMinor ? 'paid' : 'partially_paid';
    }

    private function history(
        string $providerId,
        string $obligationId,
        string $from,
        string $to,
        ?string $actorUserId,
        ?string $reason,
        ?string $correlationId,
    ): void {
        $now = now();

        DB::table('payment_obligation_status_history')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $providerId,
            'obligation_id' => $obligationId,
            'from_status' => $from,
            'to_status' => $to,
            'reason' => $reason,
            'actor_user_id' => $actorUserId,
            // No user behind a gateway callback: the provider is the actor, and the
            // ledger entry it produced is the evidence.
            'actor_role' => $actorUserId === null ? 'system' : 'provider',
            'occurred_at' => $now,
            'correlation_id' => $correlationId,
            'created_at' => $now,
        ]);
    }

    private function isDuplicateKey(Throwable $exception): bool
    {
        return DatabaseErrors::driverCode($exception) === DatabaseErrors::DUPLICATE_ENTRY;
    }
}
