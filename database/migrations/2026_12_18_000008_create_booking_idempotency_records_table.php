<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Idempotency records for booking requests.
 *
 * The key is stored as a hash, never in clear, together with a fingerprint of the
 * request: the same key with the same payload replays the first result, and the
 * same key with a different payload is refused instead of silently booking
 * something else.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('booking_idempotency_records', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('actor_user_id', 36);
            $table->string('operation', 40);
            $table->char('key_hash', 64);
            $table->char('request_fingerprint', 64);
            $table->char('result_reference', 36)->nullable();
            $table->string('result_status', 30);
            $table->dateTime('expires_at', 6);
            $table->dateTime('created_at', 6)->nullable();
            $table->dateTime('updated_at', 6)->nullable();

            $table->unique(
                ['actor_user_id', 'operation', 'key_hash'],
                'booking_idempotency_actor_operation_key_unique'
            );
            $table->index('expires_at', 'booking_idempotency_expires_index');
            $table->foreign('actor_user_id', 'booking_idempotency_actor_foreign')
                ->references('id')
                ->on('users')
                ->cascadeOnDelete();
        });

        DB::statement(
            "ALTER TABLE `booking_idempotency_records` ADD CONSTRAINT `booking_idempotency_status_chk`
             CHECK (`result_status` IN ('confirmed', 'pending_approval', 'awaiting_payment'))"
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_idempotency_records');
    }
};
