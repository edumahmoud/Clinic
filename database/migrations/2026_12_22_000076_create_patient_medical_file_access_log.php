<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Access metadata only; never stores medical payloads. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('patient_medical_file_access_log', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('patient_id', 36);
            $table->char('actor_user_id', 36);
            $table->char('provider_id', 36)->nullable();
            $table->string('action', 32);
            $table->dateTime('occurred_at', 6);
            $table->index(['patient_id', 'occurred_at'], 'patient_med_file_access_patient_idx');
            $table->foreign('patient_id')->references('id')->on('patients')->restrictOnDelete();
            $table->foreign('actor_user_id')->references('id')->on('users')->restrictOnDelete();
            $table->foreign('provider_id')->references('id')->on('providers')->restrictOnDelete();
        });

        // The access trail is evidence and must never be rewritten or erased.
        foreach (['update', 'delete'] as $operation) {
            DB::statement(
                "create trigger patient_medical_file_access_log_no_{$operation} before {$operation} on patient_medical_file_access_log
                 for each row signal sqlstate '45000'
                 set message_text = 'patient_medical_file_access_log is append-only'"
            );
        }
    }

    public function down(): void
    {
        foreach (['update', 'delete'] as $operation) {
            DB::statement("drop trigger if exists patient_medical_file_access_log_no_{$operation}");
        }

        Schema::dropIfExists('patient_medical_file_access_log');
    }
};
