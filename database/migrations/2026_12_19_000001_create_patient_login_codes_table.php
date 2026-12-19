<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The one-time codes a patient signs in with.
 *
 * Only the hash is stored: the plain code exists in the request that sends it and
 * nowhere else. A code is single-use, expires in minutes, and stops accepting
 * attempts after a few tries.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('patient_login_codes', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->string('phone', 20);
            $table->char('code_hash', 64);
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->dateTime('expires_at', 6);
            $table->dateTime('consumed_at', 6)->nullable();
            $table->dateTime('created_at', 6)->nullable();

            $table->index(['phone', 'consumed_at'], 'patient_login_codes_phone_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('patient_login_codes');
    }
};
