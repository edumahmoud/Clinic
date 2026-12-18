<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('appointment_status_history', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('provider_id', 36);
            $table->char('appointment_id', 36);
            $table->string('from_status', 30)->nullable();
            $table->string('to_status', 30);
            // Why the transition happened: the cancellation reason, the expiry cause.
            $table->string('reason', 255)->nullable();
            $table->char('actor_user_id', 36)->nullable();
            // Who acted: patient, provider, platform, or system for the expiry sweep.
            $table->string('actor_role', 20)->nullable();
            $table->dateTime('occurred_at', 6);
            $table->string('correlation_id', 64)->nullable();
            $table->dateTime('created_at', 6)->nullable();

            $table->unique(['provider_id', 'id'], 'appointment_status_history_provider_id_id_unique');
            $table->index(
                ['provider_id', 'appointment_id', 'occurred_at'],
                'appointment_status_history_appointment_index'
            );
            $table->foreign(['provider_id', 'appointment_id'], 'appointment_status_history_appointment_foreign')
                ->references(['provider_id', 'id'])
                ->on('appointments')
                ->cascadeOnDelete();
            $table->foreign('actor_user_id', 'appointment_status_history_actor_foreign')
                ->references('id')
                ->on('users')
                ->nullOnDelete();
        });

        // Append-only enforced by the server, not by convention: a history row
        // that can be rewritten proves nothing about what happened.
        DB::statement(
            "create trigger appointment_status_history_no_update before update on appointment_status_history
             for each row signal sqlstate '45000'
             set message_text = 'appointment_status_history is append-only'"
        );
        DB::statement(
            "create trigger appointment_status_history_no_delete before delete on appointment_status_history
             for each row signal sqlstate '45000'
             set message_text = 'appointment_status_history is append-only'"
        );
    }

    public function down(): void
    {
        DB::statement('drop trigger if exists appointment_status_history_no_update');
        DB::statement('drop trigger if exists appointment_status_history_no_delete');

        Schema::dropIfExists('appointment_status_history');
    }
};
