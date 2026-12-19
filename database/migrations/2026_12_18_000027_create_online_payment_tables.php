<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Online payments: what we asked a provider to collect, and what the provider told us.
 *
 * The obligation stays the source of truth for what the patient owes. An intent is a
 * request to collect it, and a webhook event is the provider's word for what happened;
 * neither can change an obligation on its own, because settlement goes through the
 * ledger in `payment_transactions` like every other payment.
 *
 * The unique key on (gateway, event_id) is what makes a repeated callback harmless:
 * the second delivery of the same provider event cannot be recorded twice.
 *
 * Lock risk: new tables. Forward fix: additive only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('online_payment_intents', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('provider_id', 36);
            $table->char('obligation_id', 36);
            $table->string('gateway', 30);
            // Ours, sent to the provider as its special reference: the one identifier
            // that survives every provider's callback shape.
            $table->string('reference', 64);
            $table->string('external_reference', 100)->nullable();
            $table->string('external_transaction_id', 100)->nullable();
            $table->string('status', 20)->default('started');
            $table->bigInteger('amount_minor');
            $table->char('currency', 3);
            $table->string('checkout_url', 500)->nullable();
            $table->char('created_by_user_id', 36)->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6)->nullable();
            $table->dateTime('settled_at', 6)->nullable();

            $table->unique('reference', 'online_payment_intents_reference_unique');
            $table->index(['provider_id', 'obligation_id'], 'online_payment_intents_obligation_index');
            $table->index(['gateway', 'external_reference'], 'online_payment_intents_external_index');

            $table->foreign(['provider_id', 'obligation_id'], 'online_payment_intents_obligation_foreign')
                ->references(['provider_id', 'id'])
                ->on('payment_obligations')
                ->restrictOnDelete();
            $table->foreign('created_by_user_id', 'online_payment_intents_actor_foreign')
                ->references('id')
                ->on('users')
                ->nullOnDelete();
        });

        DB::statement(
            "ALTER TABLE `online_payment_intents` ADD CONSTRAINT `online_payment_intents_status_chk`
             CHECK (`status` IN ('started', 'succeeded', 'failed', 'expired'))"
        );
        DB::statement(
            'ALTER TABLE `online_payment_intents` ADD CONSTRAINT `online_payment_intents_amount_chk`
             CHECK (`amount_minor` > 0)'
        );

        Schema::create('online_payment_webhook_events', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->string('gateway', 30);
            $table->string('event_id', 100);
            $table->string('kind', 30)->nullable();
            $table->char('provider_id', 36)->nullable();
            $table->char('intent_id', 36)->nullable();
            $table->string('status', 20);
            $table->bigInteger('amount_minor')->nullable();
            $table->char('currency', 3)->nullable();
            $table->json('payload')->nullable();
            $table->string('reason', 255)->nullable();
            $table->dateTime('received_at', 6);

            // The idempotency of the whole path rests on this key.
            $table->unique(['gateway', 'event_id'], 'online_payment_webhook_events_gateway_event_unique');
            $table->index(['provider_id', 'received_at'], 'online_payment_webhook_events_provider_index');
            $table->index(['intent_id'], 'online_payment_webhook_events_intent_index');
        });

        DB::statement(
            "ALTER TABLE `online_payment_webhook_events` ADD CONSTRAINT `online_payment_webhook_events_status_chk`
             CHECK (`status` IN ('received', 'applied', 'duplicate', 'rejected', 'unmatched'))"
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('online_payment_webhook_events');
        Schema::dropIfExists('online_payment_intents');
    }
};
