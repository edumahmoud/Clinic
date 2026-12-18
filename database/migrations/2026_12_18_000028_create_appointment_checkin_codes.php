<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A short-lived pass that checks one appointment in.
 *
 * The code is bound to the appointment, not to the patient: it is a pass for that visit,
 * it works once, and it expires. Only the hash is stored, so a copy of this table cannot
 * be used to check anyone in. Issuing a new code expires the previous unused one, so a
 * patient cannot collect a set of live passes.
 *
 * Lock risk: new table. Forward fix: additive only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('appointment_checkin_codes', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('provider_id', 36);
            $table->char('appointment_id', 36);
            $table->char('code_hash', 64);
            $table->char('issued_by_user_id', 36)->nullable();
            $table->dateTime('expires_at', 6);
            $table->dateTime('used_at', 6)->nullable();
            $table->dateTime('created_at', 6);

            $table->unique('code_hash', 'appointment_checkin_codes_hash_unique');
            $table->index(['provider_id', 'appointment_id', 'used_at'], 'appointment_checkin_codes_appointment_index');
            $table->index('expires_at', 'appointment_checkin_codes_expiry_index');

            $table->foreign(['provider_id', 'appointment_id'], 'appointment_checkin_codes_appointment_foreign')
                ->references(['provider_id', 'id'])
                ->on('appointments')
                ->cascadeOnDelete();
            $table->foreign('issued_by_user_id', 'appointment_checkin_codes_issuer_foreign')
                ->references('id')
                ->on('users')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('appointment_checkin_codes');
    }
};
