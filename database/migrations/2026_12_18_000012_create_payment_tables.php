<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Money owed and money recorded, with no gateway in the middle.
 *
 * An obligation is what the patient owes for one appointment, snapshotted at
 * booking time in integer minor units. The ledger is the record of cash actually
 * taken and given back: append-only, enforced by the server, because a ledger that
 * can be edited proves nothing. Gateways arrive later and post into this same
 * ledger; nothing here talks to a payment provider.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_obligations', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('provider_id', 36);
            $table->char('appointment_id', 36);
            // Integer minor units only: money is never a float.
            $table->bigInteger('amount_minor');
            $table->char('currency', 3);
            // The terms the patient agreed to, copied from the offering at booking.
            $table->string('collection_policy', 20);
            $table->bigInteger('price_minor');
            $table->string('state', 20)->default('unpaid');
            $table->dateTime('created_at', 6)->nullable();
            $table->dateTime('updated_at', 6)->nullable();

            $table->unique(['provider_id', 'id'], 'payment_obligations_provider_id_id_unique');
            // Release one: one obligation per appointment.
            $table->unique(['provider_id', 'appointment_id'], 'payment_obligations_appointment_unique');
            $table->index(['provider_id', 'state'], 'payment_obligations_state_index');
            $table->foreign(['provider_id', 'appointment_id'], 'payment_obligations_appointment_foreign')
                ->references(['provider_id', 'id'])
                ->on('appointments')
                ->restrictOnDelete();
        });

        DB::statement(
            "ALTER TABLE `payment_obligations` ADD CONSTRAINT `payment_obligations_state_chk`
             CHECK (`state` IN ('unpaid', 'partially_paid', 'paid', 'refunded', 'void'))"
        );
        DB::statement(
            'ALTER TABLE `payment_obligations` ADD CONSTRAINT `payment_obligations_amount_chk`
             CHECK (`amount_minor` >= 0)'
        );

        Schema::create('payment_transactions', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('provider_id', 36);
            $table->char('obligation_id', 36);
            $table->string('type', 20);
            $table->bigInteger('amount_minor');
            $table->char('currency', 3);
            $table->string('method', 20);
            // The key the caller retried with, hashed: the raw key is never stored.
            $table->char('idempotency_key_hash', 64)->nullable();
            $table->char('actor_user_id', 36)->nullable();
            $table->string('reason', 255)->nullable();
            $table->dateTime('occurred_at', 6);
            $table->dateTime('created_at', 6)->nullable();

            $table->unique(['provider_id', 'id'], 'payment_transactions_provider_id_id_unique');
            $table->index(['provider_id', 'obligation_id', 'occurred_at'], 'payment_transactions_obligation_index');
            // A retried request cannot become a second entry: NULL keys stay
            // distinct, so entries without a key are unaffected.
            $table->unique(['obligation_id', 'idempotency_key_hash'], 'payment_transactions_idempotency_unique');
            $table->foreign(['provider_id', 'obligation_id'], 'payment_transactions_obligation_foreign')
                ->references(['provider_id', 'id'])
                ->on('payment_obligations')
                ->restrictOnDelete();
            $table->foreign('actor_user_id', 'payment_transactions_actor_foreign')
                ->references('id')
                ->on('users')
                ->nullOnDelete();
        });

        DB::statement(
            "ALTER TABLE `payment_transactions` ADD CONSTRAINT `payment_transactions_type_chk`
             CHECK (`type` IN ('payment', 'refund'))"
        );
        DB::statement(
            'ALTER TABLE `payment_transactions` ADD CONSTRAINT `payment_transactions_amount_chk`
             CHECK (`amount_minor` > 0)'
        );

        Schema::create('payment_obligation_status_history', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('provider_id', 36);
            $table->char('obligation_id', 36);
            $table->string('from_status', 30)->nullable();
            $table->string('to_status', 30);
            $table->string('reason', 255)->nullable();
            $table->char('actor_user_id', 36)->nullable();
            $table->string('actor_role', 20)->nullable();
            $table->dateTime('occurred_at', 6);
            $table->string('correlation_id', 64)->nullable();
            $table->dateTime('created_at', 6)->nullable();

            $table->unique(['provider_id', 'id'], 'payment_obligation_history_provider_id_id_unique');
            $table->index(['provider_id', 'obligation_id', 'occurred_at'], 'payment_obligation_history_index');
            $table->foreign(['provider_id', 'obligation_id'], 'payment_obligation_history_obligation_foreign')
                ->references(['provider_id', 'id'])
                ->on('payment_obligations')
                ->cascadeOnDelete();
            $table->foreign('actor_user_id', 'payment_obligation_history_actor_foreign')
                ->references('id')
                ->on('users')
                ->nullOnDelete();
        });

        // Append-only, enforced by the server for both money tables and the history.
        foreach (['payment_transactions', 'payment_obligation_status_history'] as $table) {
            foreach (['update', 'delete'] as $operation) {
                DB::statement(
                    "create trigger {$table}_no_{$operation} before {$operation} on {$table}
                     for each row signal sqlstate '45000'
                     set message_text = '{$table} is append-only'"
                );
            }
        }
    }

    public function down(): void
    {
        foreach (['payment_transactions', 'payment_obligation_status_history'] as $table) {
            foreach (['update', 'delete'] as $operation) {
                DB::statement("drop trigger if exists {$table}_no_{$operation}");
            }
        }

        Schema::dropIfExists('payment_obligation_status_history');
        Schema::dropIfExists('payment_transactions');
        Schema::dropIfExists('payment_obligations');
    }
};
