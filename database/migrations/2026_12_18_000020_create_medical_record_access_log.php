<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Who read a clinical note, when, for which appointment, and from which side.
 *
 * The log holds no clinical content: not the diagnosis, not the notes, not the
 * record's text. It answers "who looked at this" and nothing else, which is what
 * makes it safe to keep. Append-only, like the record itself.
 *
 * Lock risk: new table. Forward fix: additive only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('medical_record_access_log', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('provider_id', 36);
            $table->char('appointment_id', 36);
            $table->char('actor_user_id', 36);
            $table->string('actor_role', 20);
            $table->dateTime('occurred_at', 6);

            $table->index(['provider_id', 'appointment_id', 'occurred_at'], 'medical_record_access_appointment_index');
            $table->index(['provider_id', 'actor_user_id', 'occurred_at'], 'medical_record_access_actor_index');

            $table->foreign(['provider_id', 'appointment_id'], 'medical_record_access_appointment_foreign')
                ->references(['provider_id', 'id'])
                ->on('appointments')
                ->restrictOnDelete();
            $table->foreign('actor_user_id', 'medical_record_access_actor_foreign')
                ->references('id')
                ->on('users')
                ->restrictOnDelete();
        });

        DB::statement(
            "ALTER TABLE `medical_record_access_log` ADD CONSTRAINT `medical_record_access_role_chk`
             CHECK (`actor_role` IN ('doctor', 'staff', 'patient', 'platform'))"
        );

        // A read log that can be edited is not an audit trail.
        foreach (['update', 'delete'] as $operation) {
            DB::statement(
                "create trigger medical_record_access_log_no_{$operation} before {$operation} on medical_record_access_log
                 for each row signal sqlstate '45000'
                 set message_text = 'medical_record_access_log is append-only'"
            );
        }
    }

    public function down(): void
    {
        foreach (['update', 'delete'] as $operation) {
            DB::statement("drop trigger if exists medical_record_access_log_no_{$operation}");
        }

        Schema::dropIfExists('medical_record_access_log');
    }
};
