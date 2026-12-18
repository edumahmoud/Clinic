<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Who changed what inside a clinic, when, and from where.
 *
 * The log covers administrative changes: the catalogue, staff assignments, schedules and
 * the provider's own status. It carries no clinical content and no personal data beyond
 * the actor's user id, so it is safe to keep and safe to show the provider's supervisor.
 * Append-only, like the record access log: a log that can be edited is not evidence.
 *
 * Lock risk: new table. Forward fix: additive only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('provider_audit_log', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('provider_id', 36);
            $table->char('actor_user_id', 36)->nullable();
            $table->string('actor_role', 30);
            $table->string('action', 60);
            $table->string('entity_type', 40);
            $table->char('entity_id', 36)->nullable();
            $table->char('branch_id', 36)->nullable();
            $table->json('before_state')->nullable();
            $table->json('after_state')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->dateTime('occurred_at', 6);

            $table->index(['provider_id', 'occurred_at'], 'provider_audit_log_provider_time_index');
            $table->index(['provider_id', 'entity_type', 'entity_id', 'occurred_at'], 'provider_audit_log_entity_index');
            $table->index(['provider_id', 'actor_user_id', 'occurred_at'], 'provider_audit_log_actor_index');

            $table->foreign('provider_id', 'provider_audit_log_provider_foreign')
                ->references('id')
                ->on('providers')
                ->restrictOnDelete();
            $table->foreign('actor_user_id', 'provider_audit_log_actor_foreign')
                ->references('id')
                ->on('users')
                ->restrictOnDelete();
        });

        DB::statement(
            "ALTER TABLE `provider_audit_log` ADD CONSTRAINT `provider_audit_log_role_chk`
             CHECK (`actor_role` IN ('provider_supervisor', 'staff', 'doctor', 'platform', 'system'))"
        );

        foreach (['update', 'delete'] as $operation) {
            DB::statement(
                "create trigger provider_audit_log_no_{$operation} before {$operation} on provider_audit_log
                 for each row signal sqlstate '45000'
                 set message_text = 'provider_audit_log is append-only'"
            );
        }
    }

    public function down(): void
    {
        foreach (['update', 'delete'] as $operation) {
            DB::statement("drop trigger if exists provider_audit_log_no_{$operation}");
        }

        Schema::dropIfExists('provider_audit_log');
    }
};
